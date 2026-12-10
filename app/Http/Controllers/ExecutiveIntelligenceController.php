<?php

namespace App\Http\Controllers;

use App\Domain\Administration\AdminAudit;
use App\Domain\Administration\Modules;
use App\Domain\Marketing\BriefingPeriod;
use App\Domain\Marketing\ExecutiveKpiService;
use App\Domain\Marketing\InsightGenerator;
use App\Domain\Marketing\InsightSnapshot;
use App\Jobs\GenerateInsightJob;
use App\Models\AlertEvent;
use App\Models\AlertRule;
use App\Models\ExecutiveBriefing;
use App\Models\ExecutiveBriefingDelivery;
use App\Models\ExecutiveBriefingOptout;
use App\Models\InsightRun;
use App\Models\KpiTarget;
use App\Models\KpiTargetRevision;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * The executive intelligence board: KPIs, targets, alerts, reviewed AI insights and briefings.
 *
 * Every figure is read from stored facts, so the board still opens when a provider is down. The panel
 * is one page with real tab URLs, and each action re-checks its own permission on the server rather
 * than relying on the sidebar: reading needs `executive.view`, configuring targets and briefings needs
 * `executive.manage`, alert rules need `alerts.manage`, requesting a narrative needs
 * `insights.generate` and approving one needs `insights.review`. Nothing here changes a campaign, a
 * budget, a message or a customer record.
 */
class ExecutiveIntelligenceController extends Controller
{
    /** The tabs this screen can render. */
    public const TABS = ['overview', 'targets', 'alerts', 'insights', 'briefings'];

    public function index(Request $request, ExecutiveKpiService $kpi)
    {
        $this->guard($request);
        $organizationId = $this->organisation($request);
        $user = $request->user();

        $allowed = $this->allowedTabs($user);
        $tab = (string) $request->query('tab', 'overview');
        if (! in_array($tab, $allowed, true)) {
            $tab = $allowed[0];
        }

        $products = $kpi->products($organizationId);
        $requested = $request->query('product');
        $product = is_string($requested) && in_array($requested, $products, true) ? $requested : '';

        $period = $kpi->period(
            is_string($request->query('from')) ? $request->query('from') : null,
            is_string($request->query('to')) ? $request->query('to') : null
        );

        $snapshot = $kpi->snapshot($organizationId, $product, $period['from'], $period['to']);

        $targets = KpiTarget::query()
            ->where('organization_id', $organizationId)
            ->when($product !== '', fn ($query) => $query->where('product_name', $product))
            ->with(['owner', 'revisions'])
            ->orderByDesc('period_end')
            ->orderBy('metric')
            ->limit(100)
            ->get();

        $rules = AlertRule::query()
            ->where('organization_id', $organizationId)
            ->orderBy('name')
            ->limit(100)
            ->get();

        $alertEvents = AlertEvent::query()
            ->where('organization_id', $organizationId)
            ->with('rule')
            ->orderByDesc('triggered_at')
            ->limit(50)
            ->get();

        $runs = InsightRun::query()
            ->where('organization_id', $organizationId)
            ->with(['requester', 'reviewer'])
            ->orderByDesc('created_at')
            ->limit(25)
            ->get();

        $briefings = ExecutiveBriefing::query()
            ->where('organization_id', $organizationId)
            ->orderBy('name')
            ->limit(50)
            ->get();

        $deliveries = ExecutiveBriefingDelivery::query()
            ->where('organization_id', $organizationId)
            ->with(['recipient', 'briefing'])
            ->orderByDesc('created_at')
            ->limit(50)
            ->get();

        $optedOut = ExecutiveBriefingOptout::query()
            ->where('organization_id', $organizationId)
            ->where('user_id', $user->id)
            ->exists();

        return view('marketing.intelligence', [
            'tab' => $tab,
            'tabs' => $allowed,
            'products' => $products,
            'product' => $product,
            'period' => $period,
            'snapshot' => $snapshot,
            'targets' => $targets,
            'rules' => $rules,
            'alertEvents' => $alertEvents,
            'runs' => $runs,
            'briefings' => $briefings,
            'deliveries' => $deliveries,
            'optedOut' => $optedOut,
            'metricOptions' => ExecutiveKpiService::METRICS,
            'units' => KpiTarget::UNITS,
            'directions' => KpiTarget::DIRECTIONS,
            'alertDirections' => AlertRule::DIRECTIONS,
            'cadences' => ExecutiveBriefing::CADENCES,
            'timezones' => timezone_identifiers_list(),
            'aiConfigured' => app(InsightGenerator::class)->configured(),
            'canManage' => $this->can($user, 'executive.manage'),
            'canManageAlerts' => $this->can($user, 'alerts.manage'),
            'canGenerate' => $this->can($user, 'insights.generate'),
            'canReview' => $this->can($user, 'insights.review'),
        ]);
    }

    /** Save a target for one metric, product and period, keeping the previous value as a revision. */
    public function storeTarget(Request $request, ExecutiveKpiService $kpi)
    {
        $this->guard($request);
        $this->requirePermission($request, 'executive.manage');
        $organizationId = $this->organisation($request);
        $products = $kpi->products($organizationId);

        $data = $request->validate([
            'metric' => ['required', 'string', Rule::in($kpi->metricIds())],
            'product_name' => ['nullable', 'string', 'max:120'],
            'period_start' => ['required', 'date'],
            'period_end' => ['required', 'date', 'after_or_equal:period_start'],
            'target' => ['required', 'numeric', 'min:0', 'max:999999999999'],
            'unit' => ['required', 'string', Rule::in(KpiTarget::UNITS)],
            'direction' => ['required', 'string', Rule::in(KpiTarget::DIRECTIONS)],
            'owner_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        $product = trim((string) ($data['product_name'] ?? ''));
        abort_unless($product === '' || in_array($product, $products, true), 422, 'Choose a product that belongs to this organization.');

        $definition = $kpi->definition($data['metric']);
        abort_unless($definition !== null, 422, 'Choose a published executive metric.');
        // The unit is not free text: it must be the unit the metric is measured in, so a target can
        // never be compared with a figure in a different unit.
        abort_unless($data['unit'] === $definition['unit'], 422, 'The unit does not match the chosen metric.');

        if (! empty($data['owner_id'])) {
            abort_unless($this->activeMember($organizationId, (int) $data['owner_id']), 422, 'Choose an active owner who belongs to this organization.');
        }

        $target = DB::transaction(function () use ($data, $organizationId, $product, $request) {
            $target = KpiTarget::query()->firstOrNew([
                'organization_id' => $organizationId,
                'product_name' => $product,
                'metric' => $data['metric'],
                'period_start' => $data['period_start'],
                'period_end' => $data['period_end'],
            ]);
            $previous = $target->exists ? (float) $target->target : null;

            $target->fill([
                'target' => $data['target'],
                'unit' => $data['unit'],
                'direction' => $data['direction'],
                'owner_id' => $data['owner_id'] ?? null,
                'created_by' => $target->created_by ?? $request->user()->id,
            ])->save();

            KpiTargetRevision::create([
                'kpi_target_id' => $target->id,
                'organization_id' => $organizationId,
                'metric' => $data['metric'],
                'product_name' => $product,
                'period_start' => $data['period_start'],
                'period_end' => $data['period_end'],
                'previous_target' => $previous,
                'target' => $data['target'],
                'unit' => $data['unit'],
                'direction' => $data['direction'],
                'changed_by' => $request->user()->id,
                'changed_at' => now(),
            ]);

            return $target;
        });

        AdminAudit::record('reporting.target.saved', 'kpi_targets', (int) $target->id, null, [
            'metric' => $data['metric'],
            'product_name' => $product,
            'period_start' => $data['period_start'],
            'period_end' => $data['period_end'],
            'target' => $data['target'],
        ], $organizationId);

        return back()->with('success', 'Target saved for '.$definition['label'].'. The previous value is kept in the target history.');
    }

    /** Remove the current target; its revisions are deleted with it. */
    public function deleteTarget(Request $request, int $target)
    {
        $this->guard($request);
        $this->requirePermission($request, 'executive.manage');
        $organizationId = $this->organisation($request);

        $record = KpiTarget::query()->where('organization_id', $organizationId)->whereKey($target)->firstOrFail();
        AdminAudit::record('reporting.target.deleted', 'kpi_targets', (int) $record->id, [
            'metric' => $record->metric,
            'product_name' => $record->product_name,
            'target' => (float) $record->target,
        ], null, $organizationId);
        $record->delete();

        return back()->with('success', 'The target was removed.');
    }

    /** Create an alert rule; evaluation itself runs on the queue and never in this request. */
    public function storeAlertRule(Request $request, ExecutiveKpiService $kpi)
    {
        $this->guard($request);
        $this->requirePermission($request, 'alerts.manage');
        $organizationId = $this->organisation($request);
        $products = $kpi->products($organizationId);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'metric' => ['required', 'string', Rule::in($kpi->metricIds())],
            'product_name' => ['nullable', 'string', 'max:120'],
            'direction' => ['required', 'string', Rule::in(AlertRule::DIRECTIONS)],
            'threshold' => ['required', 'numeric', 'min:0', 'max:1000'],
            'min_volume' => ['required', 'integer', 'min:0', 'max:999999999'],
            'window_days' => ['required', 'integer', 'min:1', 'max:90'],
            'cooldown_minutes' => ['required', 'integer', 'min:0', 'max:10080'],
            'team' => ['nullable', 'string', 'max:80'],
            'recipient_user_ids' => ['nullable', 'string', 'max:1000'],
        ]);

        $product = trim((string) ($data['product_name'] ?? ''));
        abort_unless($product === '' || in_array($product, $products, true), 422, 'Choose a product that belongs to this organization.');

        $ids = collect(preg_split('/\D+/', (string) ($data['recipient_user_ids'] ?? '')) ?: [])
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->take(20)
            ->values();

        foreach ($ids as $id) {
            abort_unless($this->activeMember($organizationId, $id), 422, 'Choose active recipients who belong to this organization.');
        }

        $rule = AlertRule::create([
            'organization_id' => $organizationId,
            'name' => $data['name'],
            'product_name' => $product,
            'metric' => $data['metric'],
            'direction' => $data['direction'],
            'threshold' => $data['threshold'],
            'min_volume' => $data['min_volume'],
            'window_days' => $data['window_days'],
            'cooldown_minutes' => $data['cooldown_minutes'],
            'team' => $data['team'] ?? null,
            'recipient_user_ids' => $ids->all(),
            'is_enabled' => true,
            'created_by' => $request->user()->id,
        ]);

        AdminAudit::record('reporting.alert_rule.created', 'alert_rules', (int) $rule->id, null, [
            'metric' => $rule->metric,
            'threshold' => (float) $rule->threshold,
            'direction' => $rule->direction,
        ], $organizationId);

        return back()->with('success', 'Alert rule saved. It is evaluated against complete windows only, so the first check compares full days.');
    }

    /** Pause or resume a rule without deleting its history. */
    public function toggleAlertRule(Request $request, int $rule)
    {
        $this->guard($request);
        $this->requirePermission($request, 'alerts.manage');
        $organizationId = $this->organisation($request);

        $record = AlertRule::query()->where('organization_id', $organizationId)->whereKey($rule)->firstOrFail();
        $record->forceFill(['is_enabled' => ! $record->is_enabled])->save();

        AdminAudit::record('reporting.alert_rule.updated', 'alert_rules', (int) $record->id, null, ['is_enabled' => $record->is_enabled], $organizationId);

        return back()->with('success', $record->is_enabled ? 'The alert rule is active again.' : 'The alert rule is paused. Its events are kept.');
    }

    /** Mark an alert as seen, so the feed distinguishes new problems from acknowledged ones. */
    public function acknowledgeAlert(Request $request, int $event)
    {
        $this->guard($request);
        $this->requirePermission($request, 'alerts.manage');
        $organizationId = $this->organisation($request);

        $record = AlertEvent::query()->where('organization_id', $organizationId)->whereKey($event)->firstOrFail();
        $record->forceFill([
            'status' => 'acknowledged',
            'acknowledged_at' => now(),
            'acknowledged_by' => $request->user()->id,
        ])->save();

        return back()->with('success', 'The alert is marked as acknowledged.');
    }

    /**
     * Queue an AI narrative over the authorised aggregate snapshot.
     *
     * The snapshot is built and stored before the job is dispatched, so the model sees exactly the
     * figures recorded against the run and the hash stays meaningful. A restricted product is refused
     * here, before the model is called at all, and an identical request inside ten minutes reuses the
     * waiting run instead of paying for the same answer twice.
     */
    public function generateInsight(Request $request, ExecutiveKpiService $kpi, InsightSnapshot $snapshots)
    {
        $this->guard($request);
        $this->requirePermission($request, 'insights.generate');
        $organizationId = $this->organisation($request);
        $products = $kpi->products($organizationId);

        $data = $request->validate([
            'product_name' => ['nullable', 'string', 'max:120'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $product = trim((string) ($data['product_name'] ?? ''));
        // A product outside the authorized scope is refused here, before the model is called at all.
        abort_unless($product === '' || in_array($product, $products, true), 403, 'This product is outside your authorised scope.');

        $period = $kpi->period($data['from'] ?? null, $data['to'] ?? null);
        $snapshot = $snapshots->build($organizationId, $product, $period['from'], $period['to']);

        $run = InsightRun::query()
            ->where('organization_id', $organizationId)
            ->where('requested_by', $request->user()->id)
            ->where('snapshot_hash', $snapshot['snapshot_hash'])
            ->whereIn('review_status', ['queued', 'pending', 'flagged'])
            ->where('created_at', '>=', now()->subMinutes(10))
            ->first();

        $existing = $run !== null;

        if ($run === null) {
            $run = InsightRun::create([
                'organization_id' => $organizationId,
                'requested_by' => $request->user()->id,
                'scope' => [
                    'product' => $product,
                    'from' => $period['from'],
                    'to' => $period['to'],
                    'timezone' => (string) config('erp.executive.timezone', config('app.timezone')),
                ],
                'snapshot_hash' => $snapshot['snapshot_hash'],
                'input_snapshot' => $snapshot,
                'review_status' => 'queued',
            ]);

            GenerateInsightJob::dispatch((int) $run->id)->afterCommit();

            AdminAudit::record('reporting.insight.requested', 'insight_runs', (int) $run->id, null, [
                'product' => $product,
                'from' => $period['from'],
                'to' => $period['to'],
                'snapshot_hash' => $snapshot['snapshot_hash'],
            ], $organizationId);
        }

        return back()->with('success', $existing
            ? 'An identical insight request is already waiting, so the existing run is shown instead of calling the model twice.'
            : 'Insight generation queued. It is built from this aggregate snapshot only and waits for human review before it can be distributed.');
    }

    /**
     * Record a human decision on a generated narrative.
     *
     * A flagged run may only be rejected or regenerated: its claims could not be traced to the
     * snapshot, and approving it would put an unsupported statement into a briefing.
     */
    public function reviewInsight(Request $request, int $run)
    {
        $this->guard($request);
        $this->requirePermission($request, 'insights.review');
        $organizationId = $this->organisation($request);

        $data = $request->validate([
            'decision' => ['required', 'string', Rule::in(['approved', 'rejected'])],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        $record = InsightRun::query()->where('organization_id', $organizationId)->whereKey($run)->firstOrFail();
        abort_unless($record->awaitingReview(), 422, 'This insight is not waiting for review.');

        if ($data['decision'] === 'approved') {
            abort_if($record->review_status === 'flagged', 422, 'A flagged insight cites a metric the snapshot does not support, so it can only be rejected or regenerated.');
        }

        $record->forceFill([
            'review_status' => $data['decision'],
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
            'review_note' => $data['note'] ?? null,
        ])->save();

        AdminAudit::record('reporting.insight.reviewed', 'insight_runs', (int) $record->id, null, [
            'decision' => $data['decision'],
        ], $organizationId);

        return back()->with('success', $data['decision'] === 'approved'
            ? 'The insight is approved and may appear in a briefing.'
            : 'The insight is rejected and will not be distributed.');
    }

    /** Save a weekly or monthly briefing schedule, in the recipient's chosen timezone. */
    public function storeBriefing(Request $request, BriefingPeriod $periods, ExecutiveKpiService $kpi)
    {
        $this->guard($request);
        $this->requirePermission($request, 'executive.manage');
        $organizationId = $this->organisation($request);
        $products = $kpi->products($organizationId);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'product_name' => ['nullable', 'string', 'max:120'],
            'cadence' => ['required', 'string', Rule::in(ExecutiveBriefing::CADENCES)],
            'timezone' => ['required', 'string', Rule::in(timezone_identifiers_list())],
            'weekday' => ['required', 'integer', 'min:1', 'max:7'],
            'day_of_month' => ['required', 'integer', 'min:1', 'max:28'],
            'recipient_user_ids' => ['required', 'string', 'max:1000'],
            'include_insights' => ['nullable', 'boolean'],
        ]);

        $product = trim((string) ($data['product_name'] ?? ''));
        abort_unless($product === '' || in_array($product, $products, true), 422, 'Choose a product that belongs to this organization.');

        $ids = collect(preg_split('/\D+/', (string) $data['recipient_user_ids']) ?: [])
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->take(25)
            ->values();

        abort_if($ids->isEmpty(), 422, 'Choose at least one recipient for the briefing.');

        foreach ($ids as $id) {
            abort_unless($this->activeMember($organizationId, $id), 422, 'Choose active recipients who belong to this organization.');
        }

        $briefing = new ExecutiveBriefing([
            'organization_id' => $organizationId,
            'name' => $data['name'],
            'product_name' => $product,
            'cadence' => $data['cadence'],
            'timezone' => $data['timezone'],
            'weekday' => $data['weekday'],
            'day_of_month' => $data['day_of_month'],
            'recipient_user_ids' => $ids->all(),
            'include_insights' => (bool) ($data['include_insights'] ?? true),
            'is_active' => true,
            'created_by' => $request->user()->id,
        ]);
        $briefing->next_run_at = $periods->nextRun($briefing)->toDateTimeString();
        $briefing->save();

        AdminAudit::record('reporting.briefing.created', 'executive_briefings', (int) $briefing->id, null, [
            'cadence' => $briefing->cadence,
            'timezone' => $briefing->timezone,
            'recipients' => $ids->count(),
        ], $organizationId);

        return back()->with('success', 'Briefing saved. It covers the previous complete period in '.$briefing->timezone.', and each recipient is checked again when it is sent.');
    }

    /** Pause or resume a briefing schedule. */
    public function toggleBriefing(Request $request, int $briefing, BriefingPeriod $periods)
    {
        $this->guard($request);
        $this->requirePermission($request, 'executive.manage');
        $organizationId = $this->organisation($request);

        $record = ExecutiveBriefing::query()->where('organization_id', $organizationId)->whereKey($briefing)->firstOrFail();
        $record->forceFill([
            'is_active' => ! $record->is_active,
            'next_run_at' => ! $record->is_active ? null : $periods->nextRun($record)->toDateTimeString(),
        ])->save();

        AdminAudit::record('reporting.briefing.updated', 'executive_briefings', (int) $record->id, null, ['is_active' => $record->is_active], $organizationId);

        return back()->with('success', $record->is_active ? 'The briefing is active again.' : 'The briefing is paused. Its delivery log is kept.');
    }

    /** Record or withdraw the current user's opt-out from executive briefing mail. */
    public function optOutBriefing(Request $request)
    {
        $this->guard($request);
        $this->requireAnyPermission($request, ['executive.view', 'executive.manage']);
        $organizationId = $this->organisation($request);

        $existing = ExecutiveBriefingOptout::query()
            ->where('organization_id', $organizationId)
            ->where('user_id', $request->user()->id)
            ->first();

        if ($existing !== null) {
            $existing->delete();

            return back()->with('success', 'You will receive executive briefings again.');
        }

        ExecutiveBriefingOptout::create(['organization_id' => $organizationId, 'user_id' => $request->user()->id]);

        return back()->with('success', 'You have opted out of executive briefing mail. Your access to the dashboard is unchanged.');
    }

    /**
     * Open a briefing through its signed link.
     *
     * The signature proves the link came from a briefing mail, and the permission is checked again
     * here, so forwarding the mail to a colleague without executive access opens nothing.
     */
    public function briefing(Request $request, int $briefing, string $occurrence, ExecutiveKpiService $kpi, BriefingPeriod $periods)
    {
        $this->guard($request);
        $this->requireAnyPermission($request, ['executive.view', 'executive.manage']);
        $organizationId = $this->organisation($request);

        $record = ExecutiveBriefing::query()->where('organization_id', $organizationId)->whereKey($briefing)->firstOrFail();
        $period = $periods->fromKey($occurrence);
        abort_if($period === null, 404);

        $snapshot = $kpi->snapshot($organizationId, (string) $record->product_name, $period['from'], $period['to']);

        $insights = $record->include_insights
            ? InsightRun::query()
                ->where('organization_id', $organizationId)
                ->where('review_status', 'approved')
                ->orderByDesc('generated_at')
                ->limit(25)
                ->get()
                ->filter(fn (InsightRun $run) => (string) ($run->scope['product'] ?? '') === (string) $record->product_name
                    && (string) ($run->scope['from'] ?? '') === $period['from']
                    && (string) ($run->scope['to'] ?? '') === $period['to'])
                ->take(5)
                ->values()
            : collect();

        $optedOut = ExecutiveBriefingOptout::query()
            ->where('organization_id', $organizationId)
            ->where('user_id', $request->user()->id)
            ->exists();

        return view('marketing.briefing', [
            'briefing' => $record,
            'period' => $period,
            'snapshot' => $snapshot,
            'insights' => $insights,
            'optedOut' => $optedOut,
        ]);
    }

    /** Open the board only when the marketing module and the phase flag both allow it. */
    private function guard(Request $request): void
    {
        abort_unless(app(Modules::class)->enabled('marketing'), 404);
        abort_unless((bool) config('erp.features.marketing_intelligence', true), 404);

        $user = $request->user();
        abort_unless($user !== null && ($user->isSuperAdmin() || $user->canAny([
            'executive.view', 'executive.manage', 'alerts.manage', 'insights.generate', 'insights.review',
        ])), 403);
    }

    private function requirePermission(Request $request, string $permission): void
    {
        abort_unless($this->can($request->user(), $permission), 403);
    }

    private function requireAnyPermission(Request $request, array $permissions): void
    {
        abort_unless($request->user()->isSuperAdmin() || $request->user()->canAny($permissions), 403);
    }

    private function can(User $user, string $permission): bool
    {
        return $user->isSuperAdmin() || $user->can($permission);
    }

    /**
     * The tabs this user may open, so a reviewer with only `insights.review` still reaches that tab
     * without being shown figures they are not allowed to read elsewhere.
     *
     * @return list<string>
     */
    private function allowedTabs(User $user): array
    {
        $tabs = [];
        $canRead = $this->can($user, 'executive.view') || $this->can($user, 'executive.manage');
        if ($canRead) {
            $tabs[] = 'overview';
            $tabs[] = 'targets';
        }
        if ($canRead || $this->can($user, 'alerts.manage')) {
            $tabs[] = 'alerts';
        }
        if ($canRead || $this->can($user, 'insights.generate') || $this->can($user, 'insights.review')) {
            $tabs[] = 'insights';
        }
        if ($canRead) {
            $tabs[] = 'briefings';
        }

        abort_if($tabs === [], 403);

        return $tabs;
    }

    private function activeMember(int $organizationId, int $userId): bool
    {
        return User::query()
            ->whereKey($userId)
            ->where('status', 'active')
            ->whereHas('organizations', fn ($query) => $query->whereKey($organizationId))
            ->exists();
    }

    private function organisation(Request $request): int
    {
        $id = (int) $request->user()->active_organization_id;
        abort_unless($id && $request->user()->canAccessOrganization($id), 403);

        return $id;
    }
}
