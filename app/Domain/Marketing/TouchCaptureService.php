<?php

namespace App\Domain\Marketing;

use App\Models\Lead;
use App\Models\MarketingTouch;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Capture the permitted first and last touch of a visitor and attach it to the CRM lead.
 *
 * Only the standard UTM fields, a permitted click ID, a landing path and a referrer host are kept.
 * A campaign field is discarded when it looks like an email address, a phone number or a URL, because
 * a UTM value comes from a public link and a person's details must never be copied into a report. The
 * landing URL keeps its scheme, host and path and loses its query string for the same reason. Consent
 * is recorded as it was asserted at submission: "granted" only when a box was ticked, otherwise
 * "unknown", and never guessed from the fact that a form was filled in.
 *
 * A touch is identified by a deterministic event key, so the same provider event or the same form
 * submission replayed writes no second row. Direct arrivals are labelled direct, which is what lets
 * the last non-direct model skip them and still credit the paid touch behind them.
 */
class TouchCaptureService
{
    /** The five standard UTM fields and the column each one is stored in. */
    public const UTM_FIELDS = [
        'utm_source' => 'source',
        'utm_medium' => 'medium',
        'utm_campaign' => 'campaign',
        'utm_content' => 'content',
        'utm_term' => 'term',
    ];

    /** Permitted click IDs and the source each one implies when no UTM source was supplied. */
    public const CLICK_IDS = [
        'gclid' => 'google',
        'gbraid' => 'google',
        'wbraid' => 'google',
        'fbclid' => 'meta',
        'msclkid' => 'microsoft',
        'ttclid' => 'tiktok',
        'li_fat_id' => 'linkedin',
        'scclid' => 'snapchat',
    ];

    /** A campaign value longer than this is truncated instead of being rejected. */
    private const MAX_FIELD_LENGTH = 190;

    /**
     * Remember the arrival on the landing page so the form submission can still see it.
     *
     * The first touch is only written once for a campaign; the last touch is replaced on every arrival.
     * A direct visit is stored as direct so the model can name it, while the last non-direct model
     * still credits the paid touch behind it.
     */
    public function remember(Request $request, int $organizationId, ?int $campaignId, string $intake = 'landing', ?string $productName = null): void
    {
        if (! $request->hasSession()) {
            return;
        }

        $current = $this->normalise($request, 'last', $intake, $productName, true);
        if ($current === null) {
            return;
        }

        $key = $this->sessionKey($organizationId, $campaignId);
        $stored = (array) $request->session()->get($key, []);
        if (empty($stored['first'])) {
            $stored['first'] = ['position' => 'first'] + $current;
        }
        $stored['last'] = $current;
        $request->session()->put($key, $stored);
    }

    /**
     * The touches a lead captured now should carry: the remembered first touch and this arrival.
     *
     * @return list<array<string, mixed>>
     */
    public function pending(Request $request, int $organizationId, ?int $campaignId, string $intake = 'form', ?string $productName = null): array
    {
        $stored = $request->hasSession()
            ? (array) $request->session()->get($this->sessionKey($organizationId, $campaignId), [])
            : [];

        $touches = [];
        if (is_array($stored['first'] ?? null)) {
            $touches[] = $stored['first'];
        }

        $current = $this->normalise($request, 'last', $intake, $productName, false);
        if ($current !== null) {
            $touches[] = $current;
        } elseif (is_array($stored['last'] ?? null)) {
            $touches[] = ['position' => 'last'] + $stored['last'];
        }

        return $this->dedupe($touches);
    }

    /**
     * Build the touch a provider told us about, such as a Meta or Google lead-form submission.
     *
     * @param  array<string, mixed>  $payload
     * @return list<array<string, mixed>>
     */
    public function fromProvider(string $intake, array $payload): array
    {
        $touch = [
            'position' => 'last',
            'source' => $this->clean($payload['source'] ?? null),
            'medium' => $this->clean($payload['medium'] ?? null),
            'campaign' => $this->clean($payload['campaign'] ?? null),
            'content' => $this->clean($payload['content'] ?? null),
            'term' => $this->clean($payload['term'] ?? null),
            'click_id_type' => $this->clean($payload['click_id_type'] ?? null, 24),
            'click_id' => $this->clean($payload['click_id'] ?? null, 190),
            'landing_url' => $this->landingUrl($payload['landing_url'] ?? null),
            'referrer_host' => $this->host($payload['referrer'] ?? null),
            'occurred_at' => $this->moment($payload['occurred_at'] ?? null),
            'consent_status' => in_array($payload['consent_status'] ?? null, MarketingTouch::CONSENT_STATUSES, true)
                ? (string) $payload['consent_status']
                : 'unknown',
            'intake' => $intake,
            'product_name' => $this->clean($payload['product_name'] ?? null, 120),
            'event_key' => $this->identifier($payload['event_key'] ?? null, 128),
        ];

        if ($touch['source'] === null && $touch['medium'] === null && $touch['campaign'] === null
            && $touch['click_id'] === null && $touch['landing_url'] === null && $touch['event_key'] === null) {
            return [];
        }

        return [$touch];
    }

    /**
     * Persist the touches for a lead, ignoring any event that was already stored.
     *
     * @param  list<array<string, mixed>>  $touches
     * @return int the number of new touch rows
     */
    public function capture(Lead $lead, array $touches, ?int $campaignId = null, ?string $productName = null): int
    {
        $created = 0;
        foreach ($touches as $touch) {
            if (! is_array($touch)) {
                continue;
            }

            $occurred = $this->moment($touch['occurred_at'] ?? null);
            $eventKey = (string) ($touch['event_key'] ?? '');
            if ($eventKey === '') {
                $eventKey = $this->eventKey($lead, $touch, $occurred);
            }

            $row = MarketingTouch::query()->firstOrCreate(
                ['organization_id' => (int) $lead->organization_id, 'event_key' => $eventKey],
                [
                    'lead_id' => (int) $lead->id,
                    'opportunity_id' => $lead->opportunity_id ? (int) $lead->opportunity_id : null,
                    'marketing_campaign_id' => $campaignId,
                    'product_name' => $this->clean($touch['product_name'] ?? $productName, 120),
                    'position' => in_array($touch['position'] ?? null, MarketingTouch::POSITIONS, true) ? (string) $touch['position'] : 'last',
                    'intake' => in_array($touch['intake'] ?? null, MarketingTouch::INTAKES, true) ? (string) $touch['intake'] : 'form',
                    'source' => $this->clean($touch['source'] ?? null),
                    'medium' => $this->clean($touch['medium'] ?? null),
                    'campaign' => $this->clean($touch['campaign'] ?? null),
                    'content' => $this->clean($touch['content'] ?? null),
                    'term' => $this->clean($touch['term'] ?? null),
                    'click_id_type' => $this->clean($touch['click_id_type'] ?? null, 24),
                    'click_id' => $this->clean($touch['click_id'] ?? null, 190),
                    'landing_url' => $this->landingUrl($touch['landing_url'] ?? null),
                    'referrer_host' => $this->host($touch['referrer_host'] ?? $touch['referrer'] ?? null),
                    'occurred_at' => $occurred,
                    'consent_status' => in_array($touch['consent_status'] ?? null, MarketingTouch::CONSENT_STATUSES, true)
                        ? (string) $touch['consent_status']
                        : 'unknown',
                    'captured_at' => now(),
                ]
            );

            if ($row->wasRecentlyCreated) {
                $created++;
            }
        }

        return $created;
    }

    /**
     * Read the allowlisted tracking fields out of a request and normalise them.
     *
     * @return array<string, mixed>|null
     */
    private function normalise(Request $request, string $position, string $intake, ?string $productName, bool $allowDirect): ?array
    {
        $input = $request->all();

        $touch = [
            'position' => $position,
            'source' => null,
            'medium' => null,
            'campaign' => null,
            'content' => null,
            'term' => null,
            'click_id_type' => null,
            'click_id' => null,
            'landing_url' => $this->landingUrl($input['landing_url'] ?? null)
                ?? $this->landingUrl($request->isMethod('GET') ? $request->url() : $request->headers->get('referer')),
            'referrer_host' => $this->externalHost($request->headers->get('referer'))
                ?? $this->externalHost($input['referrer'] ?? null),
            'occurred_at' => CarbonImmutable::now(),
            'consent_status' => $request->boolean('email_consent') || $request->boolean('sms_consent') ? 'granted' : 'unknown',
            'intake' => $intake,
            'product_name' => $this->clean($productName ?? ($input['product'] ?? null), 120),
            'event_key' => null,
        ];

        foreach (self::UTM_FIELDS as $field => $column) {
            $touch[$column] = $this->clean($input[$field] ?? null);
        }

        foreach (array_keys(self::CLICK_IDS) as $clickId) {
            $value = $this->clean($input[$clickId] ?? null, 190);
            if ($value !== null) {
                $touch['click_id'] = $value;
                $touch['click_id_type'] = $clickId;

                break;
            }
        }

        if ($touch['source'] === null && $touch['click_id_type'] !== null) {
            $touch['source'] = self::CLICK_IDS[$touch['click_id_type']];
            $touch['medium'] = $touch['medium'] ?? 'cpc';
        }

        if ($touch['source'] === null && $touch['medium'] === null && $touch['campaign'] === null
            && $touch['click_id'] === null && $touch['content'] === null && $touch['term'] === null) {
            if ($touch['referrer_host'] !== null) {
                $touch['source'] = $touch['referrer_host'];
                $touch['medium'] = 'referral';
            } elseif ($allowDirect) {
                $touch['source'] = 'direct';
                $touch['medium'] = '(direct)';
            } else {
                return null;
            }
        }

        return $touch;
    }

    /**
     * Collapse a stored first touch and the current arrival into the rows a lead should carry.
     *
     * @param  list<array<string, mixed>>  $touches
     * @return list<array<string, mixed>>
     */
    private function dedupe(array $touches): array
    {
        $seen = [];
        $rows = [];
        foreach ($touches as $touch) {
            $touch['occurred_at'] = $this->moment($touch['occurred_at'] ?? null);
            $key = $this->fingerprint($touch);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $rows[] = $touch;
        }

        return $rows;
    }

    /**
     * A stable identity for one stored touch.
     *
     * @param  array<string, mixed>  $touch
     */
    private function eventKey(Lead $lead, array $touch, CarbonImmutable $occurred): string
    {
        return hash('sha256', implode('|', [
            (int) $lead->organization_id,
            (int) $lead->id,
            (string) ($touch['position'] ?? ''),
            (string) ($touch['source'] ?? ''),
            (string) ($touch['medium'] ?? ''),
            (string) ($touch['campaign'] ?? ''),
            (string) ($touch['content'] ?? ''),
            (string) ($touch['term'] ?? ''),
            (string) ($touch['click_id'] ?? ''),
            (string) ($touch['landing_url'] ?? ''),
            $occurred->format('Y-m-d H:i:s'),
        ]));
    }

    /**
     * @param  array<string, mixed>  $touch
     */
    private function fingerprint(array $touch): string
    {
        return sha1(implode('|', [
            (string) ($touch['source'] ?? ''),
            (string) ($touch['medium'] ?? ''),
            (string) ($touch['campaign'] ?? ''),
            (string) ($touch['content'] ?? ''),
            (string) ($touch['term'] ?? ''),
            (string) ($touch['click_id'] ?? ''),
            (string) ($touch['landing_url'] ?? ''),
            (string) ($touch['referrer_host'] ?? ''),
        ]));
    }

    private function sessionKey(int $organizationId, ?int $campaignId): string
    {
        return 'marketing.touch.'.$organizationId.'.'.($campaignId ?? 'none');
    }

    private function moment(mixed $value): CarbonImmutable
    {
        if ($value instanceof \DateTimeInterface) {
            return CarbonImmutable::instance($value);
        }

        if (is_string($value) && trim($value) !== '') {
            try {
                return CarbonImmutable::parse($value);
            } catch (\Throwable) {
                // A malformed provider timestamp is treated as "now", never as a missing event.
            }
        }

        return CarbonImmutable::now();
    }

    /**
     * Keep a short, evidence-bearing campaign value and drop anything that could identify a person.
     */
    private function clean(mixed $value, int $max = self::MAX_FIELD_LENGTH): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $value = strip_tags((string) $value);
        $value = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value) ?? '';
        $value = trim(preg_replace('/\s+/u', ' ', $value) ?? '');

        if ($value === '') {
            return null;
        }

        // An email address, an absolute URL or a run of seven or more digits is not a campaign value.
        if (preg_match('/@|https?:|(?:\d[\s().+-]?){7,}/i', $value) === 1) {
            return null;
        }

        return Str::limit($value, $max, '');
    }

    /**
     * An internal identifier, such as a provider's own event key.
     *
     * A provider key legitimately contains long digit runs (Meta's page and lead IDs are numeric), so the
     * person-identifying filter that applies to reportable fields must not reject it. Only a bounded token
     * of letters, digits and separators is kept, and it is never shown as a marketing value.
     */
    private function identifier(mixed $value, int $max): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $value = trim(preg_replace('/[\x00-\x1F\x7F]+/u', '', (string) $value) ?? '');
        if ($value === '' || preg_match('/^[A-Za-z0-9_:.\-]+$/', $value) !== 1) {
            return null;
        }

        return Str::limit($value, $max, '');
    }

    /** A URL reduced to scheme, host and path so no query parameter or fragment is stored. */
    private function landingUrl(mixed $value): ?string
    {
        if (! is_scalar($value) || trim((string) $value) === '') {
            return null;
        }

        $parts = parse_url(trim((string) $value));
        if (! is_array($parts) || ! in_array(mb_strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true)) {
            return null;
        }

        $host = mb_strtolower((string) ($parts['host'] ?? ''));
        if ($host === '') {
            return null;
        }

        $port = isset($parts['port']) ? ':'.(int) $parts['port'] : '';
        $path = (string) ($parts['path'] ?? '/');

        return Str::limit($parts['scheme'].'://'.$host.$port.$path, 255, '');
    }

    /** A referrer host, unless it is this installation's own host (a self-referral is not evidence). */
    private function externalHost(mixed $value): ?string
    {
        $host = $this->host($value);
        if ($host === null) {
            return null;
        }

        $own = mb_strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));

        return $own !== '' && $host === $own ? null : $host;
    }

    private function host(mixed $value): ?string
    {
        if (! is_scalar($value) || trim((string) $value) === '') {
            return null;
        }

        $candidate = trim((string) $value);
        $host = parse_url(str_contains($candidate, '://') ? $candidate : 'https://'.$candidate, PHP_URL_HOST);
        if (! is_string($host) || $host === '') {
            return null;
        }

        return $this->clean(mb_strtolower($host), self::MAX_FIELD_LENGTH);
    }
}
