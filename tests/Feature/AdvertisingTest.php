<?php

namespace Tests\Feature;

use App\Domain\Integrations\AdvertisingReporting;
use App\Jobs\SyncAdAccountJob;
use App\Models\AdAccount;
use App\Models\AdDailyFact;
use App\Models\AdFxRate;
use App\Models\MarketingPlatformConnection;
use App\Models\Organization;
use App\Models\User;
use App\Support\WorkspaceNavigation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Phase 4: read-only advertising performance.
 *
 * The screen never contacts a provider; the adapters do. Each test fakes the provider response, then
 * asserts the grain a figure was stored under, the currency and attribution window kept beside it, and
 * that a missing exchange rate or a missing permission never becomes a number.
 */
class AdvertisingTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $adsManager;

    protected function setUp(): void
    {
        parent::setUp();
        URL::forceScheme('https');

        foreach ([
            'marketing.view',
            'marketing.analytics.view',
            'ads.view',
            'ads.cost.view',
            'ads.mapping.manage',
        ] as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $this->organization = Organization::create(['name' => 'GWO SEVO', 'code' => 'GWO']);
        $this->adsManager = $this->userFor($this->organization, 'Advertising Manager', [
            'marketing.analytics.view',
            'ads.view',
            'ads.cost.view',
            'ads.mapping.manage',
        ]);
    }

    public function test_google_cost_micros_is_stored_as_native_currency_at_each_separate_grain(): void
    {
        $connection = $this->googleConnection();
        $account = $this->account($connection);
        $this->fakeGoogle();

        $this->actingAsVerified($this->adsManager)
            ->from(route('marketing.advertising.index'))
            ->post(route('marketing.advertising.sync'), ['account' => $account->id])
            ->assertRedirect(route('marketing.advertising.index'))
            ->assertSessionHas('success');

        // P4-01: cost_micros 1250000 is stored as 1.25 in the account's own currency.
        $campaign = AdDailyFact::query()->where('level', 'campaign')->sole();
        $this->assertSame('1.250000', $campaign->spend);
        $this->assertSame(1250000, $campaign->cost_micros);
        $this->assertSame('GBP', $campaign->currency);
        $this->assertSame('Europe/London', $campaign->timezone);
        $this->assertSame('conversion', $campaign->action_type);
        $this->assertSame('Brand Search', $campaign->entity_name);

        // Task 4.03/4.05: the three grains exist as their own rows and are never merged.
        $this->assertSame('0.500000', AdDailyFact::query()->where('level', 'ad_group')->sole()->spend);
        $this->assertSame('0.250000', AdDailyFact::query()->where('level', 'ad')->sole()->spend);
        $this->assertSame(3, AdDailyFact::query()->count());

        $account->refresh();
        $this->assertSame('GBP', $account->currency);
        $this->assertSame('Europe/London', $account->timezone);
        $this->assertNotNull($account->last_synced_at);
        $this->assertSame(1, $account->last_summary['levels']['campaign']);
        $this->assertNull($account->last_error);

        $this->actingAsVerified($this->adsManager)
            ->get(route('marketing.advertising.index', ['report' => 'campaigns']))
            ->assertOk()
            ->assertSee('Brand Search')
            ->assertSee('1.25');
    }

    public function test_meta_figures_are_paginated_and_only_one_conversion_action_is_counted(): void
    {
        $connection = $this->metaConnection();
        $account = $this->account($connection, ['attribution_window' => '7d_click+1d_view']);
        $this->fakeMeta();

        $this->actingAsVerified($this->adsManager)
            ->post(route('marketing.advertising.sync'), ['account' => $account->id])
            ->assertSessionHas('success');

        // P4-02: both pages of the daily answer are stored, at the campaign grain only.
        $facts = AdDailyFact::query()->orderBy('fact_date')->get();
        $this->assertCount(2, $facts);
        $this->assertSame(['campaign'], $facts->pluck('level')->unique()->values()->all());
        $this->assertSame('USD', $facts->first()->currency);
        $this->assertSame('7d_click+1d_view', $facts->first()->attribution_window);
        // Task 4.04/4.05: the same conversion reported under two action types is counted once.
        $this->assertSame('5.0000', $facts->first()->reported_conversions);
        $this->assertSame('125.000000', $facts->first()->conversion_value);
        $this->assertSame('lead', $facts->first()->action_type);

        Http::assertSent(function ($request) {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            return str_contains($request->url(), '/insights')
                && ($query['level'] ?? '') === 'campaign'
                && (string) ($query['time_increment'] ?? '') === '1'
                && str_contains((string) ($query['action_attribution_windows'] ?? ''), '7d_click')
                && str_contains((string) ($query['time_range'] ?? ''), 'since');
        });
        Http::assertSent(fn ($request) => str_contains($request->url(), 'after=cursor-page-2'));
    }

    public function test_a_missing_exchange_rate_keeps_the_native_amount_and_blocks_the_consolidated_figure(): void
    {
        config(['erp.advertising.base_currency' => 'GHS']);
        $connection = $this->metaConnection();
        $account = $this->account($connection);
        $this->fakeMeta();

        $this->actingAsVerified($this->adsManager)
            ->post(route('marketing.advertising.sync'), ['account' => $account->id])
            ->assertSessionHas('success');

        // P4-03: with no approved rate the native spend is stored and the converted amount stays empty.
        $fact = AdDailyFact::query()->orderBy('fact_date')->firstOrFail();
        $this->assertSame('10.500000', $fact->spend);
        $this->assertNull($fact->converted_spend);
        $this->assertNull($fact->fx_rate);
        $this->assertSame(['USD'], $account->refresh()->last_summary['missing_fx']);

        // A second account in another currency makes a consolidated figure necessary, and it stays
        // unavailable until every currency in scope has an approved rate.
        $gbpAccount = $this->account($this->googleConnection('7778889990'));
        AdDailyFact::query()->create([
            'organization_id' => $this->organization->id,
            'ad_account_id' => $gbpAccount->id,
            'provider' => 'google_ads',
            'level' => 'campaign',
            'external_id' => '555',
            'entity_name' => 'Brand UK',
            'fact_date' => now()->subDays(3)->toDateString(),
            'currency' => 'GBP',
            'attribution_window' => 'provider_default',
            'impressions' => 100,
            'clicks' => 5,
            'spend' => 20,
            'reported_conversions' => 0,
            'conversion_value' => 0,
            'captured_at' => now(),
        ]);

        $this->actingAsVerified($this->adsManager)
            ->get(route('marketing.advertising.index'))
            ->assertOk()
            ->assertSee('No approved exchange rate covers')
            ->assertSee('Unavailable');

        // The native amount is still shown per account even when it cannot be consolidated.
        $this->actingAsVerified($this->adsManager)
            ->get(route('marketing.advertising.index', ['report' => 'campaigns']))
            ->assertOk()
            ->assertSee('21.00')
            ->assertSee('20.00');

        $this->actingAsVerified($this->adsManager)
            ->post(route('marketing.advertising.fx-rates.store'), [
                'base_currency' => 'GHS',
                'quote_currency' => 'USD',
                'rate_date' => now()->subDays(3)->toDateString(),
                'rate' => '12.5',
                'source' => 'Finance approved',
            ])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');
        $this->assertSame(1, AdFxRate::query()->count());

        $this->actingAsVerified($this->adsManager)
            ->post(route('marketing.advertising.sync'), ['account' => $account->id])
            ->assertSessionHas('success');

        $converted = AdDailyFact::query()->where('ad_account_id', $account->id)->orderBy('fact_date')->firstOrFail();
        $this->assertSame('131.250000', $converted->converted_spend);
        $this->assertSame('12.5000000000', $converted->fx_rate);
        $this->assertSame(now()->subDays(3)->toDateString(), $converted->fx_date->toDateString());
        $this->assertSame('Finance approved', $converted->fx_source);
    }

    public function test_campaign_and_ad_group_figures_are_never_added_together(): void
    {
        $account = $this->account($this->googleConnection());
        $this->fakeGoogle();

        $this->actingAsVerified($this->adsManager)
            ->post(route('marketing.advertising.sync'))
            ->assertSessionHas('success');

        $reporting = app(AdvertisingReporting::class);
        $ids = collect([$account->id]);
        $period = $reporting->period($ids);
        $campaign = $reporting->summary($ids, 'campaign', $period, true);
        $adGroup = $reporting->summary($ids, 'ad_group', $period, true);

        // Task 4.05: each grain is its own total; a campaign is not the sum of its ad groups.
        $this->assertEqualsWithDelta(1.25, $campaign['totals']['spend'], 0.0001);
        $this->assertEqualsWithDelta(0.5, $adGroup['totals']['spend'], 0.0001);
        $this->assertNotEqualsWithDelta(
            $campaign['totals']['spend'],
            $campaign['totals']['spend'] + $adGroup['totals']['spend'],
            0.0001
        );

        $this->actingAsVerified($this->adsManager)
            ->get(route('marketing.advertising.index'))
            ->assertOk()
            ->assertSee('1.25')
            ->assertSee('Campaigns');

        $this->actingAsVerified($this->adsManager)
            ->get(route('marketing.advertising.index', ['report' => 'ad_groups']))
            ->assertOk()
            ->assertSee('0.50');
    }

    public function test_no_provider_write_is_ever_attempted_and_every_request_reads(): void
    {
        $account = $this->account($this->googleConnection());
        $this->fakeGoogle();

        $this->actingAsVerified($this->adsManager)
            ->post(route('marketing.advertising.sync'), ['account' => $account->id])
            ->assertSessionHas('success');

        // P4-04: the only provider call is the documented read RPC, and nothing mutates an ad.
        Http::assertSent(fn ($request) => str_contains($request->url(), 'googleAds:search') && $request->method() === 'POST');
        Http::assertNotSent(fn ($request) => ! in_array($request->method(), ['GET', 'POST'], true));
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'mutate') || str_contains($request->url(), ':batch'));

        $methods = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => str_starts_with((string) $route->getName(), 'marketing.advertising.'))
            ->flatMap(fn ($route) => $route->methods())
            ->reject(fn ($method) => $method === 'HEAD')
            ->unique()
            ->sort()
            ->values()
            ->all();
        $this->assertSame(['GET', 'POST', 'PUT'], $methods);
    }

    public function test_another_organizations_advertising_account_cannot_be_mapped_or_synced(): void
    {
        $other = Organization::create(['name' => 'Other Co', 'code' => 'OTH']);
        $foreignConnection = MarketingPlatformConnection::query()->create([
            'organization_id' => $other->id,
            'provider' => 'google_ads',
            'account_identifier' => '9998887776',
            'label' => 'Other Brand',
            'credentials' => ['developer_token' => 'x', 'client_id' => 'x', 'client_secret' => 'x', 'refresh_token' => 'x'],
            'is_active' => true,
            'connected_at' => now(),
        ]);
        $foreignAccount = AdAccount::query()->create([
            'organization_id' => $other->id,
            'marketing_platform_connection_id' => $foreignConnection->id,
            'provider' => 'google_ads',
            'attribution_window' => 'provider_default',
            'is_active' => true,
        ]);
        Http::fake();

        $this->actingAsVerified($this->adsManager)
            ->put(route('marketing.advertising.accounts.save'), [
                'connection' => $foreignConnection->id,
                'attribution_window' => 'provider_default',
            ])
            ->assertNotFound();
        $this->actingAsVerified($this->adsManager)
            ->post(route('marketing.advertising.sync'), ['account' => $foreignAccount->id])
            ->assertNotFound();

        Http::assertNothingSent();
        $this->assertSame(1, AdAccount::query()->count());
    }

    public function test_the_screen_needs_the_advertising_permission_the_flag_and_shows_its_own_menu(): void
    {
        $this->account($this->googleConnection());
        $this->fakeGoogle();

        $reportViewer = $this->userFor($this->organization, 'Reporting Viewer', ['marketing.analytics.view']);
        $adsViewer = $this->userFor($this->organization, 'Advertising Viewer', ['ads.view']);

        $this->actingAsVerified($reportViewer)->get(route('marketing.advertising.index'))->assertForbidden();
        $this->actingAsVerified($adsViewer)->get(route('marketing.advertising.index'))->assertOk();
        // Loading figures is a mapping action, not a reading action.
        $this->actingAsVerified($adsViewer)->post(route('marketing.advertising.sync'))->assertForbidden();

        $managerNav = collect(app(WorkspaceNavigation::class)->groups($this->adsManager)['Marketing & Digital Analytics'] ?? [])->pluck('label')->all();
        $this->assertContains('Advertising', $managerNav);
        $viewerNav = collect(app(WorkspaceNavigation::class)->groups($reportViewer)['Marketing & Digital Analytics'] ?? [])->pluck('label')->all();
        $this->assertNotContains('Advertising', $viewerNav);

        config(['erp.features.marketing_advertising' => false]);
        $this->actingAsVerified($this->adsManager)->get(route('marketing.advertising.index'))->assertNotFound();
    }

    public function test_cost_figures_and_exchange_rates_are_hidden_without_the_cost_permission(): void
    {
        $account = $this->account($this->googleConnection());
        $this->fakeGoogle();
        $this->actingAsVerified($this->adsManager)
            ->post(route('marketing.advertising.sync'), ['account' => $account->id])
            ->assertSessionHas('success');

        $adsViewer = $this->userFor($this->organization, 'Advertising Viewer', ['ads.view']);

        $this->actingAsVerified($adsViewer)
            ->get(route('marketing.advertising.index', ['report' => 'campaigns']))
            ->assertOk()
            ->assertSee('ads.cost.view')
            ->assertDontSee('1.25')
            ->assertDontSee('Approved exchange rates')
            ->assertDontSee('Reporting mapping');
        // Neither can the page offer a mapping form it would refuse to save.
        $this->actingAsVerified($adsViewer)
            ->put(route('marketing.advertising.accounts.save'), [
                'connection' => $account->marketing_platform_connection_id,
                'attribution_window' => 'provider_default',
            ])
            ->assertForbidden();
    }

    public function test_a_connection_is_mapped_only_with_an_attribution_window_its_provider_supports(): void
    {
        $connection = $this->googleConnection();

        $this->actingAsVerified($this->adsManager)
            ->put(route('marketing.advertising.accounts.save'), [
                'connection' => $connection->id,
                'product_name' => 'mCini',
                'attribution_window' => '7d_click+1d_view',
            ])
            ->assertSessionHasErrors('attribution_window');
        $this->assertSame(0, AdAccount::query()->count());

        $this->actingAsVerified($this->adsManager)
            ->put(route('marketing.advertising.accounts.save'), [
                'connection' => $connection->id,
                'product_name' => 'mCini',
                'attribution_window' => 'provider_default',
            ])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $account = AdAccount::query()->sole();
        $this->assertSame('mCini', $account->product_name);
        $this->assertSame('google_ads', $account->provider);
        $this->assertSame('provider_default', $account->attribution_window);
    }

    public function test_the_console_command_isolates_a_failing_account_and_can_queue_the_rest(): void
    {
        $this->account($this->googleConnection());
        // A connection with no developer token cannot be read; the other account must still be stored.
        $this->account($this->googleConnection('5556667778', ['client_id' => 'only-a-client-id']));
        $this->fakeGoogle();

        $this->artisan('analytics:sync-ads')
            ->expectsOutputToContain('Stored 1 advertising account(s); 1 failed.')
            ->assertFailed();

        $this->assertSame(1, AdAccount::query()->whereNotNull('last_synced_at')->count());
        $this->assertSame(3, AdDailyFact::query()->count());

        Queue::fake();
        $this->artisan('analytics:sync-ads', ['--queue' => true])
            ->expectsOutputToContain('Queued 2 advertising account sync(s).')
            ->assertSuccessful();
        Queue::assertPushed(SyncAdAccountJob::class, 2);
    }

    private function googleConnection(string $identifier = '1234567890', ?array $credentials = null): MarketingPlatformConnection
    {
        return MarketingPlatformConnection::query()->create([
            'organization_id' => $this->organization->id,
            'provider' => 'google_ads',
            'account_identifier' => $identifier,
            'label' => 'GWO Brand',
            'credentials' => $credentials ?? [
                'developer_token' => 'developer-token',
                'client_id' => 'client-id',
                'client_secret' => 'client-secret',
                'refresh_token' => 'refresh-token',
            ],
            'is_active' => true,
            'connected_at' => now(),
        ]);
    }

    private function metaConnection(string $identifier = 'act_1234567890'): MarketingPlatformConnection
    {
        return MarketingPlatformConnection::query()->create([
            'organization_id' => $this->organization->id,
            'provider' => 'meta_ads',
            'account_identifier' => $identifier,
            'label' => 'GWO Meta',
            'credentials' => ['access_token' => 'meta-token', 'api_version' => 'v21.0'],
            'is_active' => true,
            'connected_at' => now(),
        ]);
    }

    /** @param array<string, mixed> $overrides */
    private function account(MarketingPlatformConnection $connection, array $overrides = []): AdAccount
    {
        return AdAccount::query()->create(array_merge([
            'organization_id' => $this->organization->id,
            'marketing_platform_connection_id' => $connection->id,
            'provider' => (string) $connection->provider,
            'attribution_window' => 'provider_default',
            'is_active' => true,
        ], $overrides));
    }

    private function userFor(Organization $organization, string $roleName, array $permissions = []): User
    {
        $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        if ($permissions) {
            $role->givePermissionTo($permissions);
        }

        $user = User::factory()->create([
            'status' => 'active',
            'active_organization_id' => $organization->id,
        ]);
        $user->organizations()->attach($organization->id, ['scope' => 'organization']);
        $user->assignRole($role);

        return $user;
    }

    /** One reported day at each Google Ads grain, with cost in micros. */
    private function fakeGoogle(int $micros = 1250000): void
    {
        $date = now()->subDays(2)->toDateString();

        Http::fake(function ($request) use ($date, $micros) {
            $url = $request->url();
            if (str_contains($url, 'oauth2.googleapis.com')) {
                return Http::response(['access_token' => 'google-ads-token', 'expires_in' => 3600]);
            }
            if (! str_contains($url, 'googleAds:search')) {
                return Http::response([], 404);
            }

            $data = $request->data();
            $query = is_array($data) ? (string) ($data['query'] ?? '') : '';

            if (str_contains($query, 'FROM customer')) {
                return Http::response(['results' => [[
                    'customer' => ['currencyCode' => 'GBP', 'timeZone' => 'Europe/London'],
                ]]]);
            }
            if (str_contains($query, 'FROM ad_group_ad')) {
                return Http::response(['results' => [[
                    'adGroupAd' => ['ad' => ['id' => '333', 'name' => 'RSA 1'], 'status' => 'ENABLED'],
                    'adGroup' => ['id' => '222'],
                    'segments' => ['date' => $date],
                    'metrics' => ['impressions' => '200', 'clicks' => '8', 'costMicros' => '250000', 'conversions' => 0, 'conversionsValue' => 0],
                ]]]);
            }
            if (str_contains($query, 'FROM ad_group')) {
                return Http::response(['results' => [[
                    'adGroup' => ['id' => '222', 'name' => 'Brand - Exact', 'status' => 'ENABLED'],
                    'campaign' => ['id' => '111'],
                    'segments' => ['date' => $date],
                    'metrics' => ['impressions' => '500', 'clicks' => '20', 'costMicros' => '500000', 'conversions' => 1, 'conversionsValue' => 100],
                ]]]);
            }
            if (str_contains($query, 'FROM campaign')) {
                return Http::response(['results' => [[
                    'campaign' => ['id' => '111', 'name' => 'Brand Search', 'status' => 'ENABLED'],
                    'segments' => ['date' => $date],
                    'metrics' => [
                        'impressions' => '1000',
                        'clicks' => '50',
                        'costMicros' => (string) $micros,
                        'conversions' => 2.5,
                        'conversionsValue' => 250,
                    ],
                ]]]);
            }

            return Http::response(['results' => []]);
        });
    }

    /** Two daily campaign rows, the second behind the provider's own paging link. */
    private function fakeMeta(): void
    {
        $first = now()->subDays(3)->toDateString();
        $second = now()->subDays(2)->toDateString();

        Http::fake(function ($request) use ($first, $second) {
            $url = $request->url();
            if (! str_contains($url, 'graph.facebook.com')) {
                return Http::response([], 404);
            }

            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
            if (! str_contains($url, '/insights')) {
                return Http::response([
                    'name' => 'GWO Meta',
                    'currency' => 'USD',
                    'timezone_name' => 'Africa/Accra',
                    'account_status' => 1,
                ]);
            }
            if (($query['level'] ?? '') !== 'campaign') {
                return Http::response(['data' => []]);
            }
            if (isset($query['after'])) {
                return Http::response(['data' => [$this->metaRow($second)]]);
            }

            return Http::response([
                'data' => [$this->metaRow($first)],
                'paging' => ['next' => 'https://graph.facebook.com/v21.0/act_1234567890/insights?level=campaign&after=cursor-page-2&access_token=meta-token'],
            ]);
        });
    }

    /** @return array<string, mixed> */
    private function metaRow(string $date): array
    {
        return [
            'date_start' => $date,
            'campaign_id' => '9001',
            'campaign_name' => 'Aspirational living',
            'spend' => '10.50',
            'impressions' => '500',
            'clicks' => '25',
            'actions' => [
                ['action_type' => 'lead', 'value' => '5'],
                ['action_type' => 'offsite_conversion.fb_pixel_lead', 'value' => '5'],
            ],
            'action_values' => [
                ['action_type' => 'lead', 'value' => '125.00'],
            ],
        ];
    }
}
