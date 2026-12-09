<?php

namespace App\Http\Controllers\CRM;

use App\Domain\Administration\Modules;
use App\Domain\CRM\LeadService;
use App\Domain\Social\MetaWebhookVerifier;
use App\Http\Controllers\Controller;
use App\Models\FacebookLeadSettings;
use App\Models\Lead;
use App\Models\WhatsAppBusinessNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class WhatsAppLeadWebhookController extends Controller
{
    public function verify(Request $request, MetaWebhookVerifier $verifier): Response
    {
        $settings = FacebookLeadSettings::query()->find(1);

        return $verifier->verifyChallenge($request, $settings?->webhook_verify_token);
    }

    public function receive(Request $request, LeadService $service, Modules $modules, MetaWebhookVerifier $verifier): JsonResponse
    {
        abort_unless($modules->enabled('crm') && $modules->enabled('social_media'), 404);

        $settings = FacebookLeadSettings::query()->find(1);
        $verifier->verifySignature($request, $settings?->app_secret);
        $payload = $request->json()->all();
        abort_unless(($payload['object'] ?? null) === 'whatsapp_business_account' && is_array($payload['entry'] ?? null), 422, 'Invalid WhatsApp webhook payload.');

        foreach ($payload['entry'] as $entry) {
            if (! is_array($entry) || ! is_array($entry['changes'] ?? null)) {
                continue;
            }

            foreach ($entry['changes'] as $change) {
                if (! is_array($change) || ($change['field'] ?? null) !== 'messages') {
                    continue;
                }

                $value = $change['value'] ?? [];
                if (! is_array($value)) {
                    continue;
                }
                $metadata = $value['metadata'] ?? [];
                $phoneNumberId = is_array($metadata) ? ($metadata['phone_number_id'] ?? null) : null;
                if (! is_string($phoneNumberId) || preg_match('/^\d+$/D', $phoneNumberId) !== 1 || ! is_array($value['messages'] ?? null)) {
                    continue;
                }

                $number = WhatsAppBusinessNumber::query()->where('phone_number_id', $phoneNumberId)->first();
                if (! $number || ! $number->is_active) {
                    continue;
                }

                $organization = $number->organization()->where('is_active', true)->first();
                abort_unless($organization, 503, 'WhatsApp Business number is mapped to an unavailable organization.');

                foreach ($value['messages'] as $message) {
                    if (! is_array($message)) {
                        continue;
                    }

                    $this->captureFirstConversationLead($message, $value, $number, (int) $organization->id, $service);
                }
            }
        }

        return response()->json(['received' => true]);
    }

    private function captureFirstConversationLead(
        array $message,
        array $value,
        WhatsAppBusinessNumber $number,
        int $organizationId,
        LeadService $service
    ): ?Lead {
        $senderId = $message['from_user_id'] ?? $message['from'] ?? null;
        if (! is_string($senderId) || $senderId === '' || ! is_string($message['id'] ?? null) || $message['id'] === '') {
            return null;
        }

        $contact = collect($value['contacts'] ?? [])->first(function ($contact) use ($message, $senderId) {
            if (! is_array($contact)) {
                return false;
            }

            return in_array($senderId, [
                $contact['user_id'] ?? null,
                $contact['wa_id'] ?? null,
            ], true) || in_array($message['from'] ?? null, [
                $contact['user_id'] ?? null,
                $contact['wa_id'] ?? null,
            ], true);
        });
        $displayName = is_array($contact) ? trim((string) ($contact['profile']['name'] ?? '')) : '';
        $nameParts = $displayName !== '' ? (preg_split('/\s+/', $displayName, 2) ?: []) : [];
        $senderPhone = $message['from'] ?? (is_array($contact) ? ($contact['wa_id'] ?? null) : null);
        $phone = is_string($senderPhone) && preg_match('/^\+?\d{6,32}$/D', $senderPhone) === 1
            ? $senderPhone
            : null;
        $data = [
            'first_name' => mb_substr(trim((string) ($nameParts[0] ?? '')) ?: 'WhatsApp', 0, 100),
            'last_name' => mb_substr(trim((string) ($nameParts[1] ?? '')) ?: 'Lead', 0, 100),
            'phone' => $phone,
            'email' => null,
            'company_name' => null,
        ];

        $captureKey = 'whatsapp:'.$number->phone_number_id.':'.substr(hash('sha256', $senderId), 0, 48);
        $payloadHash = hash('sha256', json_encode([
            'source' => 'whatsapp',
            'phone_number_id' => $number->phone_number_id,
            'sender_hash' => hash('sha256', $senderId),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($organizationId, $captureKey, $payloadHash, $data, $service) {
            DB::table('lead_capture_keys')->insertOrIgnore([
                'organization_id' => $organizationId,
                'key' => $captureKey,
                'payload_hash' => $payloadHash,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $saved = DB::table('lead_capture_keys')
                ->where('organization_id', $organizationId)
                ->where('key', $captureKey)
                ->lockForUpdate()
                ->first();

            abort_unless($saved && hash_equals($saved->payload_hash, $payloadHash), 409, 'WhatsApp contact conflicts with an existing capture.');
            if ($saved->lead_id) {
                return Lead::findOrFail($saved->lead_id);
            }

            $lead = $service->create([
                ...$data,
                'organization_id' => $organizationId,
                'source' => 'whatsapp',
                'source_detail' => 'WhatsApp Business inbound conversation',
            ], null);

            DB::table('lead_capture_keys')->where('id', $saved->id)->update([
                'lead_id' => $lead->id,
                'updated_at' => now(),
            ]);

            return $lead;
        });
    }
}
