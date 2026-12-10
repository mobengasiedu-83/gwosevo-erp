<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One observed arrival that carried marketing evidence.
 *
 * A touch is evidence, not a guess: it exists because the visitor's landing URL carried a standard UTM
 * field or a permitted click ID, because a provider told us which campaign produced the lead, or
 * because the referrer was a host other than this installation. Direct visits are stored with
 * source "direct", which is why the last non-direct model can skip them without losing the arrival.
 *
 * Campaign fields never hold a person's email address, phone number or a full URL with its query
 * string. The consent status is the one that was true when the touch was captured, so a later
 * withdrawal changes the stored preference without rewriting history.
 */
class MarketingTouch extends Model
{
    /** The position a capture can record. Attribution still orders by timestamp, not by this label. */
    public const POSITIONS = ['first', 'last'];

    /** Where the touch came from, so a report can say how the evidence was obtained. */
    public const INTAKES = ['landing', 'form', 'website', 'api', 'facebook_lead_ads', 'google_ads_lead_forms', 'manual'];

    /** Consent states. "unknown" is the honest default: no consent was asserted at capture time. */
    public const CONSENT_STATUSES = ['granted', 'withdrawn', 'unknown'];

    /** Values that mean the arrival was direct rather than produced by a campaign. */
    public const DIRECT_SOURCES = ['direct', '(direct)', '(none)', 'none'];

    protected $fillable = [
        'organization_id', 'lead_id', 'opportunity_id', 'marketing_campaign_id', 'product_name',
        'event_key', 'position', 'intake', 'source', 'medium', 'campaign', 'content', 'term',
        'click_id_type', 'click_id', 'landing_url', 'referrer_host', 'occurred_at', 'consent_status',
        'captured_at',
    ];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime', 'captured_at' => 'datetime'];
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(Opportunity::class);
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(MarketingCampaign::class, 'marketing_campaign_id');
    }

    public function scopeForOrganization(Builder $query, int $organizationId): Builder
    {
        return $query->where('organization_id', $organizationId);
    }

    /**
     * Whether this touch counts as non-direct for the last non-direct model.
     *
     * A search campaign's medium "cpc" is not direct, a social campaign's "paid_social" is not direct,
     * and a "referral" with a referrer host is not direct. Only an arrival with neither a campaign field
     * nor a click ID nor an external referrer is direct.
     */
    public function isDirect(): bool
    {
        if (filled($this->click_id) || filled($this->referrer_host)) {
            return false;
        }

        if (in_array(mb_strtolower(trim((string) $this->source)), self::DIRECT_SOURCES, true)) {
            return true;
        }

        return blank($this->source) && blank($this->medium) && blank($this->campaign);
    }
}
