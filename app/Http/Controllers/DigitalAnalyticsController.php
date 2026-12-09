<?php

namespace App\Http\Controllers;

use App\Domain\Administration\Modules;
use App\Domain\Integrations\GoogleAnalyticsSyncService;
use App\Models\GoogleAnalyticsAppSettings;
use App\Models\GoogleAnalyticsConnection;
use App\Models\GoogleAnalyticsSnapshot;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Throwable;

class DigitalAnalyticsController extends Controller
{
    private const PLATFORMS = [
        'website' => 'Website',
        'mobile_app' => 'Mobile app',
        'both' => 'Website and mobile app',
    ];

    private const FREQUENCIES = [
        'manual' => 'On demand only',
        'daily' => 'Daily (scheduled)',
        'hourly' => 'Hourly (scheduled)',
    ];

    public function index(Request $request)
    {
        $this->guard($request, 'marketing.analytics.view');
        $org = $this->organisation($request);

        $connections = GoogleAnalyticsConnection::query()
            ->where('organization_id', $org)
            ->orderBy('property_id')
            ->get();
        $activeConnections = $connections->where('is_active', true)->values();
        $selected = $connections->first(fn (GoogleAnalyticsConnection $connection) => $connection->is_active
            && $connection->id === (int) $request->query('connection'));
        $scoped = $selected ? collect([$selected]) : $activeConnections;

        $snapshots = GoogleAnalyticsSnapshot::query()
            ->where('organization_id', $org)
            ->whereIn('google_analytics_connection_id', $scoped->pluck('id'))
            ->orderByDesc('period_end')
            ->orderByDesc('captured_at')
            ->get()
            ->unique('google_analytics_connection_id')
            ->keyBy('google_analytics_connection_id');

        $settings = GoogleAnalyticsAppSettings::query()->find(1);

        return view('marketing.analytics', [
            'connections' => $connections,
            'selected' => $selected,
            'snapshots' => $snapshots,
            'summary' => $this->summarise($scoped, $snapshots),
            'configured' => $settings !== null && filled($settings->client_id) && filled($settings->client_secret),
            'platforms' => self::PLATFORMS,
            'frequencies' => self::FREQUENCIES,
            'canManage' => $request->user()->can('marketing.analytics.manage'),
        ]);
    }

    public function sync(Request $request, GoogleAnalyticsSyncService $sync)
    {
        $this->guard($request, 'marketing.analytics.manage');
        $org = $this->organisation($request);
        $data = $request->validate(['connection' => ['nullable', 'integer']]);

        $connectionId = null;
        if (filled($data['connection'] ?? null)) {
            $connection = GoogleAnalyticsConnection::query()
                ->where('organization_id', $org)
                ->whereKey((int) $data['connection'])
                ->first();
            abort_unless($connection, 404);
            if (! $connection->is_active) {
                return back()->withErrors(['analytics' => 'This GA4 property connection is disabled. Enable it in Integration & API Management → Connector settings before loading new figures.']);
            }
            $connectionId = $connection->id;
        }

        try {
            $result = $sync->syncOrganization($org, $connectionId);
        } catch (Throwable $exception) {
            return back()->withErrors(['analytics' => $exception->getMessage()]);
        }

        $message = $result['synced'].' Google Analytics snapshot(s) stored from the connected properties.';
        if ($result['skipped'] > 0) {
            $message .= ' '.$result['skipped'].' property connection(s) still need a connected Google account.';
        }
        foreach ($result['failed'] as $failure) {
            $message .= ' Property '.$failure['property_id'].': '.$failure['message'];
        }

        Log::channel('integrations')->info('Google Analytics snapshot sync requested.', [
            'organization_id' => $org,
            'property_id' => $connectionId ? GoogleAnalyticsConnection::query()->whereKey($connectionId)->value('property_id') : null,
            'synced' => $result['synced'],
            'skipped' => $result['skipped'],
            'failed' => count($result['failed']),
            'actor_id' => $request->user()->id,
        ]);

        return back()->with($result['failed'] === [] ? 'success' : 'warning', $message);
    }

    public function updateMapping(Request $request, int $connection)
    {
        $this->guard($request, 'marketing.analytics.manage');
        $org = $this->organisation($request);
        $model = GoogleAnalyticsConnection::query()
            ->where('organization_id', $org)
            ->findOrFail($connection);

        $data = $request->validate([
            'product_name' => ['nullable', 'string', 'max:120'],
            'platform' => ['nullable', Rule::in(array_keys(self::PLATFORMS))],
            'business_owner' => ['nullable', 'string', 'max:120'],
            'technical_owner' => ['nullable', 'string', 'max:120'],
            'sync_frequency' => ['required', Rule::in(array_keys(self::FREQUENCIES))],
        ]);

        $model->forceFill($data)->save();

        Log::channel('integrations')->info('Google Analytics property mapping updated.', [
            'organization_id' => $org,
            'property_id' => (string) $model->property_id,
            'sync_frequency' => $data['sync_frequency'],
            'actor_id' => $request->user()->id,
        ]);

        return back()->with('success', 'Property mapping saved. Product name, owners, and sync frequency do not change the read-only connection.');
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

    /**
     * Combine the latest stored snapshot per property into one product-level view.
     * Google Analytics figures are aggregate only; nothing here identifies an individual visitor.
     */
    private function summarise(Collection $connections, Collection $snapshots): array
    {
        $totals = ['sessions' => 0, 'active_users' => 0, 'conversions' => 0];
        $previous = ['sessions' => 0, 'active_users' => 0, 'conversions' => 0];
        $channels = [];
        $trend = [];
        $products = [];
        $capturedAt = null;

        foreach ($connections as $connection) {
            $snapshot = $snapshots->get($connection->id);
            $product = [
                'id' => $connection->id,
                'property_id' => (string) $connection->property_id,
                'name' => filled($connection->product_name) ? $connection->product_name : 'GA4 Property '.$connection->property_id,
                'platform' => self::PLATFORMS[$connection->platform] ?? null,
                'business_owner' => $connection->business_owner,
                'technical_owner' => $connection->technical_owner,
                'sync_frequency' => self::FREQUENCIES[$connection->sync_frequency] ?? self::FREQUENCIES['manual'],
                'connected' => filled($connection->refresh_token),
                'last_synced_at' => $connection->last_synced_at,
                'last_error' => $connection->last_error,
                'captured_at' => $snapshot?->captured_at,
            ];

            foreach (['sessions', 'active_users', 'conversions'] as $metric) {
                $value = (int) ($snapshot?->totals[$metric] ?? 0);
                $product[$metric] = $value;
                $totals[$metric] += $value;
                $previous[$metric] += (int) ($snapshot?->previous_totals[$metric] ?? 0);
            }
            $products[] = $product;

            if (! $snapshot) {
                continue;
            }
            if ($capturedAt === null || $snapshot->captured_at->greaterThan($capturedAt)) {
                $capturedAt = $snapshot->captured_at;
            }
            foreach ($snapshot->channels ?? [] as $channel) {
                $name = (string) ($channel['channel'] ?? 'Unassigned');
                $channels[$name] ??= ['channel' => $name, 'sessions' => 0, 'active_users' => 0, 'conversions' => 0];
                foreach (['sessions', 'active_users', 'conversions'] as $metric) {
                    $channels[$name][$metric] += (int) ($channel[$metric] ?? 0);
                }
            }
            foreach ($snapshot->trend ?? [] as $point) {
                $date = (string) ($point['date'] ?? '');
                if ($date === '') {
                    continue;
                }
                $trend[$date] ??= ['date' => $date, 'sessions' => 0, 'active_users' => 0];
                $trend[$date]['sessions'] += (int) ($point['sessions'] ?? 0);
                $trend[$date]['active_users'] += (int) ($point['active_users'] ?? 0);
            }
        }

        $channels = array_values($channels);
        usort($channels, fn (array $a, array $b) => $b['sessions'] <=> $a['sessions']);
        usort($products, fn (array $a, array $b) => $b['sessions'] <=> $a['sessions']);
        ksort($trend);

        return [
            'totals' => $totals,
            'previous' => $previous,
            'changes' => [
                'sessions' => $this->change($totals['sessions'], $previous['sessions']),
                'active_users' => $this->change($totals['active_users'], $previous['active_users']),
                'conversions' => $this->change($totals['conversions'], $previous['conversions']),
            ],
            'channels' => $channels,
            'trend' => array_values($trend),
            'products' => $products,
            'captured_at' => $capturedAt,
        ];
    }

    /** Percentage change against the previous period, or null when there is no comparable baseline. */
    private function change(int $current, int $previous): ?float
    {
        if ($previous <= 0) {
            return $current === 0 ? 0.0 : null;
        }

        return round(($current - $previous) / $previous * 100, 1);
    }
}
