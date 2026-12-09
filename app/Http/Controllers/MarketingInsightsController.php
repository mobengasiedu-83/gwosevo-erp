<?php

namespace App\Http\Controllers;

use App\Domain\Administration\Modules;
use App\Domain\Integrations\ConnectorAccess;
use App\Domain\Integrations\ConnectorReporting;
use App\Domain\Integrations\MarketingPlatformCatalog;
use App\Domain\Integrations\MarketingPlatformInsights;
use App\Domain\Integrations\MarketingPlatformReporter;
use App\Domain\Integrations\ProviderRequestException;
use App\Models\MarketingPlatformConnection;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

/**
 * Read-only insight dashboards for the connector groups.
 *
 * Google Analytics keeps its own reporting screen because it stores a full 28-day snapshot. Every
 * other read-only connector keeps a small figure snapshot on its connection, written during the
 * access check. These boards render that snapshot per connector group so the figures have a home
 * outside the integration settings dialog. Nothing here contacts a provider unless the user asks for
 * a refresh, and no credential is ever rendered.
 */
class MarketingInsightsController extends Controller
{
    public function index(Request $request, MarketingPlatformInsights $insights, ?string $category = null)
    {
        $this->guard($request, 'marketing.analytics.view');
        $org = $this->organisation($request);

        $categories = MarketingPlatformCatalog::CATEGORIES;
        $visible = ConnectorAccess::viewable($request->user(), $categories);
        if ($category !== null && ! in_array($category, $visible, true)) {
            abort(404);
        }

        $connections = MarketingPlatformConnection::query()
            ->where('organization_id', $org)
            ->orderBy('provider')
            ->orderBy('account_identifier')
            ->get();

        $canRefresh = ConnectorAccess::manageable($request->user(), $categories) !== []
            && app(Modules::class)->enabled('integrations');

        return view('marketing.insights', [
            'category' => $category,
            'categories' => array_intersect_key($categories, array_flip($visible)),
            'board' => $insights->board($connections, $categories, $visible, $category),
            'canRefresh' => $canRefresh,
        ]);
    }

    /**
     * Re-run the documented read-only access check for the enabled connections the user manages.
     *
     * The check also refreshes the stored figure snapshot, so the board shows current numbers
     * without the operator opening each connector dialog.
     */
    public function refresh(Request $request, MarketingPlatformReporter $reporter, ConnectorReporting $reporting)
    {
        $this->guard($request, 'marketing.analytics.view');
        abort_unless(app(Modules::class)->enabled('integrations'), 404);
        $org = $this->organisation($request);

        $data = $request->validate([
            'category' => ['nullable', 'string', Rule::in(array_keys(MarketingPlatformCatalog::CATEGORIES))],
        ]);
        $category = $data['category'] ?? null;

        $categories = MarketingPlatformCatalog::CATEGORIES;
        $manageable = ConnectorAccess::manageable($request->user(), $categories);
        abort_unless($manageable !== [], 403);
        if ($category !== null) {
            abort_unless(in_array($category, $manageable, true), 403);
        }

        $connections = MarketingPlatformConnection::query()
            ->where('organization_id', $org)
            ->where('is_active', true)
            ->orderBy('provider')
            ->get()
            ->filter(function (MarketingPlatformConnection $connection) use ($manageable, $category) {
                $group = MarketingPlatformCatalog::definition((string) $connection->provider)['category'] ?? null;

                return $group !== null
                    && in_array($group, $manageable, true)
                    && ($category === null || $group === $category);
            })
            ->values();

        if ($connections->isEmpty()) {
            return back()->with('warning', 'No enabled connection in this group can be checked with your permissions. Add a connection in Integration & API Management → Connector settings first.');
        }

        $checked = 0;
        $skipped = 0;
        $failed = [];
        foreach ($connections as $connection) {
            $definition = MarketingPlatformCatalog::definition((string) $connection->provider);
            if ($definition === null) {
                continue;
            }
            if (! is_array($connection->credentials) || $connection->credentials === []) {
                $skipped++;

                continue;
            }

            try {
                $result = $reporter->check($connection);
            } catch (ConnectionException|ProviderRequestException $exception) {
                $connection->forceFill([
                    'last_checked_at' => now(),
                    'last_error' => MarketingPlatformCatalog::failureSummary((string) $definition['name'], $exception),
                ])->save();
                $failed[] = (string) $definition['name'];

                continue;
            }

            $connection->forceFill([
                'last_checked_at' => now(),
                'last_error' => null,
                'last_summary' => $result,
            ])->save();
            // Every reading is kept so the connector reporting screens can show a trend.
            $reporting->record($connection, $result, 'dashboard');
            $checked++;
        }

        Log::channel('integrations')->info('Connector insights refreshed from the marketing dashboard.', [
            'organization_id' => $org,
            'category' => $category,
            'checked' => $checked,
            'skipped' => $skipped,
            'failed' => count($failed),
            'actor_id' => $request->user()->id,
        ]);

        $message = $checked.' connection(s) returned fresh read-only figures.';
        if ($skipped > 0) {
            $message .= ' '.$skipped.' connection(s) have no saved credentials yet.';
        }
        if ($failed !== []) {
            $message .= ' Failed: '.implode(', ', array_unique($failed)).'. Check each connector in Integration & API Management.';
        }

        return back()->with($failed === [] ? 'success' : 'warning', $message);
    }

    private function guard(Request $request, string $ability): void
    {
        abort_unless(app(Modules::class)->enabled('marketing'), 404);
        abort_unless($request->user()->can($ability), 403);
    }

    private function organisation(Request $request): int
    {
        $id = (int) $request->user()->active_organization_id;
        abort_unless($id && $request->user()->canAccessOrganization($id), 403);

        return $id;
    }
}
