<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Guards every parameterless GET screen against a server error when the most
 * privileged account opens it. Routes that need a record id are covered by the
 * per-module feature tests.
 */
class RouteSmokeTest extends TestCase
{
    use RefreshDatabase;

    /** Routes that answer outside the 2xx/3xx range by design. */
    private const EXPECTED_STATUS = [
        // No brand logo has been uploaded in the fixture, so there is nothing to serve.
        'branding.logo' => 404,
        // Meta page connections refuse to start until the app credentials are set.
        'social.settings.facebook-pages.oauth-start' => 503,
    ];

    public function test_every_parameterless_get_screen_opens_for_an_administrator(): void
    {
        $this->seed();
        Http::fake();

        $organization = Organization::where('code', 'GWO-SEVO')->firstOrFail();
        $admin = User::factory()->create(['password' => 'FixturePass!12345', 'status' => 'active', 'active_organization_id' => $organization->id]);
        $admin->assignRole('Administrator');
        $admin->organizations()->attach($organization->id, ['scope' => 'organization']);

        // Provider callbacks, machine endpoints and the framework's own dashboards
        // are not screens a person opens from the menu.
        $skipPrefixes = ['horizon', 'sanctum', 'livewire', 'storage', 'auth/', 'webhooks', 'oauth', '_ignition', 'up', 'logout', 'api/'];
        $failures = [];
        $checked = 0;

        foreach (app('router')->getRoutes() as $route) {
            if (! in_array('GET', $route->methods(), true)) {
                continue;
            }

            $uri = $route->uri();
            if (str_contains($uri, '{')) {
                continue;
            }
            foreach ($skipPrefixes as $prefix) {
                if (str_starts_with($uri, $prefix)) {
                    continue 2;
                }
            }

            $name = $route->getName() ?? $uri;
            $checked++;

            try {
                $status = $this->actingAsVerified($admin)->get('/'.$uri)->getStatusCode();
            } catch (\Throwable $e) {
                $failures[$name] = get_class($e).' on /'.$uri.': '.$e->getMessage();

                continue;
            }

            $expected = self::EXPECTED_STATUS[$name] ?? null;
            if ($expected !== null ? $status !== $expected : $status >= 400) {
                $failures[$name] = 'HTTP '.$status.' on /'.$uri;
            }
        }

        $this->assertGreaterThan(100, $checked, 'Route enumeration returned too few screens to be meaningful.');
        $this->assertSame([], $failures);
    }
}
