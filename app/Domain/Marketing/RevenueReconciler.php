<?php

namespace App\Domain\Marketing;

use App\Domain\Integrations\AdvertisingFx;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Rebuild the money facts attribution is allowed to credit, using Finance's own documents.
 *
 * A deal is billed by one or more approved invoices. "booked" is the invoice's net amount, "collected"
 * is a posted payment's amount less the tax share it carried, and "refund" is an issued credit note
 * stored as a negative amount. Tax is kept beside each fact and never attributed: the tax belongs to
 * Finance, so net revenue is what a campaign can be credited with. Every fact is keyed by Finance's own
 * event identity, which is why re-reading the same invoice or payment never adds the amount twice.
 *
 * Currency and exchange live here too. A fact keeps the document's currency and a converted amount only
 * when Finance approved a rate for that currency and day; a missing rate leaves the converted figure
 * empty and is reported as unavailable instead of being guessed.
 */
class RevenueReconciler
{
    /** Finance statuses where an invoice has been approved and issued, so its amount is booked. */
    public const BOOKED_STATUSES = ['issued', 'part_paid', 'paid', 'overdue'];

    public function __construct(private AdvertisingFx $fx) {}

    /**
     * Replace the derived revenue facts for an organization, or for one deal.
     *
     * @return array{deals: int, facts: int}
     */
    public function rebuild(int $organizationId, ?int $opportunityId = null): array
    {
        if (! Schema::hasTable('revenue_facts') || ! Schema::hasTable('finance_invoices')) {
            return ['deals' => 0, 'facts' => 0];
        }

        $base = $this->baseCurrency();

        $invoices = DB::table('finance_invoices')
            ->where('organization_id', $organizationId)
            ->whereNotNull('opportunity_id')
            ->when($opportunityId !== null, fn ($query) => $query->where('opportunity_id', $opportunityId))
            ->orderBy('id')
            ->get([
                'id', 'opportunity_id', 'currency', 'invoice_date', 'issued_at', 'subtotal', 'tax_total',
                'total', 'status',
            ]);

        $facts = 0;
        DB::transaction(function () use ($organizationId, $opportunityId, $invoices, $base, &$facts) {
            DB::table('revenue_facts')
                ->where('organization_id', $organizationId)
                ->when($opportunityId !== null, fn ($query) => $query->where('opportunity_id', $opportunityId))
                ->delete();

            foreach ($invoices as $invoice) {
                $dealId = (int) $invoice->opportunity_id;
                $currency = $this->currency($invoice->currency) ?? $base;

                if (in_array((string) $invoice->status, self::BOOKED_STATUSES, true)) {
                    $this->write(
                        $organizationId, $dealId, (int) $invoice->id, 'invoice:'.$invoice->id.':booked',
                        'booked', (float) $invoice->subtotal, (float) $invoice->tax_total, $currency,
                        $invoice->issued_at ?? $invoice->invoice_date, $base
                    );
                    $facts++;
                }

                $allocations = DB::table('finance_payment_allocations as a')
                    ->join('finance_payments as p', 'p.id', '=', 'a.payment_id')
                    ->where('a.invoice_id', $invoice->id)
                    ->where('p.status', 'posted')
                    ->orderBy('a.id')
                    ->get(['a.id', 'a.amount', 'p.paid_on', 'p.currency']);

                foreach ($allocations as $allocation) {
                    // The payment settles the gross total, so the tax share travels with the allocation.
                    $share = (float) $invoice->total > 0
                        ? min(1.0, max(0.0, (float) $allocation->amount / (float) $invoice->total))
                        : 0.0;
                    $tax = round((float) $invoice->tax_total * $share, 6);
                    $net = round((float) $allocation->amount - $tax, 6);

                    $this->write(
                        $organizationId, $dealId, (int) $invoice->id, 'payment:'.$allocation->id.':collected',
                        'collected', $net, $tax, $this->currency($allocation->currency) ?? $currency,
                        $allocation->paid_on, $base
                    );
                    $facts++;
                }

                // A credit note carries no currency of its own: it reduces the invoice, so it is read
                // in the invoice's currency and never converted from an implied one.
                $notes = DB::table('finance_credit_notes')
                    ->where('invoice_id', $invoice->id)
                    ->where('status', 'issued')
                    ->orderBy('id')
                    ->get(['id', 'subtotal', 'tax_total', 'issued_at', 'created_at']);

                foreach ($notes as $note) {
                    $this->write(
                        $organizationId, $dealId, (int) $invoice->id, 'credit_note:'.$note->id.':refund',
                        'refund', -abs((float) $note->subtotal), -abs((float) $note->tax_total),
                        $currency, $note->issued_at ?? $note->created_at, $base
                    );
                    $facts++;
                }
            }
        }, 3);

        return ['deals' => $invoices->pluck('opportunity_id')->unique()->count(), 'facts' => $facts];
    }

    /**
     * Net revenue for one deal and basis, including refunds.
     *
     * @return array{amount: float|null, currency: string|null, refunds: float}
     */
    public function revenueFor(int $organizationId, int $opportunityId, string $basis): array
    {
        if (! Schema::hasTable('revenue_facts')) {
            return ['amount' => null, 'currency' => null, 'refunds' => 0.0];
        }

        $facts = DB::table('revenue_facts')
            ->where('organization_id', $organizationId)
            ->where('opportunity_id', $opportunityId)
            ->whereIn('basis', [$basis, 'refund'])
            ->get(['basis', 'amount', 'currency']);

        $currencies = $facts->pluck('currency')->filter()->unique();
        $refunds = (float) $facts->where('basis', 'refund')->sum('amount');

        // Two currencies cannot be added into one honest total, so the credit is reported as unavailable.
        if ($currencies->count() > 1) {
            return ['amount' => null, 'currency' => null, 'refunds' => round($refunds, 6)];
        }

        $amount = (float) $facts->where('basis', $basis)->sum('amount') + $refunds;

        return [
            'amount' => round($amount, 6),
            'currency' => $currencies->first(),
            'refunds' => round($refunds, 6),
        ];
    }

    /** The reporting currency a consolidated figure is converted into. */
    public function baseCurrency(): string
    {
        $code = strtoupper((string) config('erp.attribution.base_currency', 'GHS'));

        return preg_match('/^[A-Z]{3}$/', $code) === 1 ? $code : 'GHS';
    }

    private function write(
        int $organizationId,
        int $opportunityId,
        int $invoiceId,
        string $sourceEventId,
        string $basis,
        float $amount,
        float $taxAmount,
        string $currency,
        mixed $eventDate,
        string $baseCurrency,
    ): void {
        $day = $this->day($eventDate);
        $conversion = $this->fx->convert($organizationId, $baseCurrency, $currency, $day, $amount);

        DB::table('revenue_facts')->insert([
            'organization_id' => $organizationId,
            'opportunity_id' => $opportunityId,
            'invoice_id' => $invoiceId,
            'source_event_id' => $sourceEventId,
            'basis' => $basis,
            'amount' => round($amount, 6),
            'tax_amount' => round($taxAmount, 6),
            'currency' => $currency,
            'event_date' => $day,
            'converted_amount' => $conversion['converted'],
            'fx_rate' => $conversion['rate'],
            'fx_date' => $conversion['date'],
            'captured_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function currency(mixed $value): ?string
    {
        $code = strtoupper(trim((string) $value));

        return preg_match('/^[A-Z]{3}$/', $code) === 1 ? $code : null;
    }

    private function day(mixed $value): string
    {
        if ($value instanceof \DateTimeInterface) {
            return CarbonImmutable::instance($value)->toDateString();
        }

        try {
            return CarbonImmutable::parse((string) $value)->toDateString();
        } catch (\Throwable) {
            return CarbonImmutable::now()->toDateString();
        }
    }
}
