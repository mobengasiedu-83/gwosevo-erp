<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One authoritative money fact for a deal, taken from Finance.
 *
 * Finance writes the invoice, the payment and the credit note; attribution only records what those
 * documents say, net of tax, with their own currency and date. A fact is identified by Finance's own
 * event identity, so re-reading the same invoice or the same posted payment never adds the amount
 * twice. "booked" is the approved invoice net amount, "collected" is the posted payment net amount and
 * "refund" is an issued credit note stored as a negative amount.
 */
class RevenueFact extends Model
{
    /** Booked is invoiced, collected is paid, refund is an issued credit note. */
    public const BASES = ['booked', 'collected', 'refund'];

    protected $fillable = [
        'organization_id', 'opportunity_id', 'invoice_id', 'source_event_id', 'basis', 'amount',
        'tax_amount', 'currency', 'event_date', 'converted_amount', 'fx_rate', 'fx_date', 'captured_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:6',
            'tax_amount' => 'decimal:6',
            'converted_amount' => 'decimal:6',
            'fx_rate' => 'decimal:10',
            'event_date' => 'date:Y-m-d',
            'fx_date' => 'date:Y-m-d',
            'captured_at' => 'datetime',
        ];
    }

    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(Opportunity::class);
    }

    public function scopeForOrganization(Builder $query, int $organizationId): Builder
    {
        return $query->where('organization_id', $organizationId);
    }

    public function isRefund(): bool
    {
        return $this->basis === 'refund';
    }
}
