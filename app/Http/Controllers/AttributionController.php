<?php

namespace App\Http\Controllers;

use App\Domain\Administration\Modules;
use App\Domain\Marketing\AttributionEngine;
use App\Domain\Marketing\AttributionReporting;
use App\Jobs\ReconcileAttributionJob;
use App\Models\AttributionResult;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * The attribution board: a lead-cohort funnel, the credit one model gave, and the reconciliation of that
 * credit against Finance's own revenue.
 *
 * Everything on this page is read from stored facts, so opening it never contacts a provider and never
 * recomputes a credit. One model is read at a time, because two models added together would credit the
 * same deal twice. A deal with no touch is kept in its own unknown bucket rather than being folded into
 * a channel. Money is shown in its native currency and consolidated only where Finance approved the
 * rate; a figure that cannot be converted is labelled unavailable instead of being guessed.
 *
 * Reading needs `marketing.attribution.view`; refreshing the figures needs
 * `marketing.attribution.manage`, and the refresh is queued so a large portfolio does not hold up the
 * request.
 */
class AttributionController extends Controller
{
    /** The tabs this screen can render. */
    public const TABS = ['funnel', 'credits', 'reconciliation'];

    public function index(Request $request, AttributionReporting $reporting, AttributionEngine $engine)
    {
        $this->authorizeView($request);
        $org = $this->organisation($request);

        $tab = (string) $request->query('tab', 'funnel');
        $tab = in_array($tab, self::TABS, true) ? $tab : 'funnel';

        $models = $engine->models();
        $model = (string) $request->query('model', (string) array_key_first($models));
        $model = array_key_exists($model, $models) ? $model : (string) array_key_first($models);

        $basis = (string) $request->query('basis', AttributionResult::BASES[0]);
        $basis = in_array($basis, AttributionResult::BASES, true) ? $basis : AttributionResult::BASES[0];

        $products = $reporting->products($org);
        $requestedProduct = $request->query('product');
        $product = is_string($requestedProduct) && in_array($requestedProduct, $products, true) ? $requestedProduct : null;

        $period = $reporting->period(
            is_string($request->query('from')) ? $request->query('from') : null,
            is_string($request->query('to')) ? $request->query('to') : null
        );

        $perPage = max(5, min(100, (int) $request->query('per_page', 25)));
        $page = max(1, (int) $request->query('page', 1));
        $credits = $reporting->creditRows($org, $model, $basis, $product, $period['from'], $period['to'], $perPage, $page);

        return view('marketing.attribution', [
            'tab' => $tab,
            'tabs' => self::TABS,
            'models' => $models,
            'model' => $model,
            'modelLabel' => (string) config('erp.attribution.models.'.$model.'.label', $model),
            'basis' => $basis,
            'bases' => AttributionResult::BASES,
            'products' => $products,
            'product' => $product,
            'period' => $period,
            'funnel' => $reporting->funnel($org, $product, $period['from'], $period['to']),
            'credits' => $credits,
            'rows' => new LengthAwarePaginator(
                $credits['rows'],
                $credits['total'],
                $perPage,
                $page,
                ['path' => route('marketing.attribution.index'), 'query' => $request->query()]
            ),
            'reconciliation' => $reporting->reconciliation($org, $product, $period['from'], $period['to']),
            'freshness' => $reporting->freshness($org, $model),
            'canManage' => $request->user()->isSuperAdmin() || $request->user()->can('marketing.attribution.manage'),
            'lookbackDays' => max(1, (int) config('erp.attribution.lookback_days', 30)),
            'staleAfterHours' => max(1, (int) config('erp.attribution.stale_after_hours', 48)),
        ]);
    }

    /** Ask the queue to re-price the organization's deals from Finance's current documents. */
    public function run(Request $request)
    {
        $this->authorizeManage($request);
        $org = $this->organisation($request);

        ReconcileAttributionJob::dispatch($org)->afterCommit();

        return back()->with('success', 'Attribution is being refreshed from Finance\'s current invoices, payments and credit notes. The board shows the stored figures until the run finishes.');
    }

    private function authorizeView(Request $request): void
    {
        abort_unless(app(Modules::class)->enabled('marketing'), 404);
        abort_unless((bool) config('erp.features.marketing_attribution', true), 404);
        abort_unless($request->user()?->can('marketing.attribution.view'), 403);
    }

    private function authorizeManage(Request $request): void
    {
        $this->authorizeView($request);
        abort_unless($request->user()?->isSuperAdmin() || $request->user()?->can('marketing.attribution.manage'), 403);
    }

    private function organisation(Request $request): int
    {
        $id = (int) $request->user()->active_organization_id;
        abort_unless($id && $request->user()->canAccessOrganization($id), 403);

        return $id;
    }
}
