<?php

namespace App\Domain\Social;

use App\Domain\CRM\LeadService;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ProviderLeadCapture
{
    public function capture(
        int $organizationId,
        string $captureKey,
        array $data,
        string $source,
        string $sourceDetail,
        LeadService $service,
        ?User $actor = null
    ): void {
        abort_if(strlen($captureKey) > 128, 422, 'Provider lead identifier is too long.');

        DB::transaction(function () use ($organizationId, $captureKey, $data, $source, $sourceDetail, $service, $actor) {
            $payloadHash = hash('sha256', json_encode(
                ['source' => $source, 'data' => $data, 'source_detail' => $sourceDetail],
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
            ));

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

            abort_unless($saved && hash_equals($saved->payload_hash, $payloadHash), 409, 'Provider lead conflicts with an existing capture.');
            if ($saved->lead_id) {
                return;
            }

            $lead = $service->create([
                ...$data,
                'organization_id' => $organizationId,
                'source' => $source,
                'source_detail' => $sourceDetail,
            ], $actor);

            DB::table('lead_capture_keys')->where('id', $saved->id)->update([
                'lead_id' => $lead->id,
                'updated_at' => now(),
            ]);
        });
    }
}
