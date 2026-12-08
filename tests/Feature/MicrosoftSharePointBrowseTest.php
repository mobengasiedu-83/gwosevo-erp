<?php

namespace Tests\Feature;

use App\Models\MicrosoftGraphAppSetting;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class MicrosoftSharePointBrowseTest extends TestCase
{
    use RefreshDatabase;

    private User $administrator;

    private int $connectionId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $organization = Organization::firstOrFail();
        $this->administrator = User::factory()->create([
            'status' => 'active',
            'active_organization_id' => $organization->id,
        ]);
        $this->administrator->assignRole('Administrator');

        $spaceId = DB::table('knowledge_spaces')->insertGetId([
            'organization_id' => $organization->id,
            'name' => 'Policies',
            'slug' => 'policies',
            'scope_type' => 'shared',
            'is_active' => true,
            'created_by' => $this->administrator->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->connectionId = DB::table('knowledge_sync_connections')->insertGetId([
            'organization_id' => $organization->id,
            'space_id' => $spaceId,
            'provider' => 'microsoft_graph',
            'name' => 'HR policies',
            'encrypted_credentials' => Crypt::encryptString(json_encode([
                'drive_id' => 'drive-id',
                'folder_id' => 'root-folder',
            ], JSON_THROW_ON_ERROR)),
            'status' => 'disabled',
            'created_by' => $this->administrator->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        MicrosoftGraphAppSetting::query()->create([
            'tenant_id' => 'tenant-id',
            'client_id' => 'client-id',
            'client_secret' => 'client-secret',
        ]);
    }

    public function test_browse_lists_only_items_in_the_mapped_folder(): void
    {
        Http::fake(function ($request) {
            if (str_contains($request->url(), 'login.microsoftonline.com')) {
                return Http::response(['access_token' => 'graph-token']);
            }
            if (str_contains($request->url(), '/items/root-folder/children')) {
                return Http::response(['value' => [
                    ['id' => 'child-folder', 'name' => 'Contracts', 'folder' => ['childCount' => 1]],
                    ['id' => 'file-id', 'name' => 'Policy.pdf', 'file' => [], 'size' => 1024],
                ]]);
            }
            if (str_contains($request->url(), '/items/root-folder')) {
                return Http::response([
                    'id' => 'root-folder',
                    'name' => 'HR policies',
                    'folder' => ['childCount' => 2],
                    'parentReference' => ['id' => 'drive-root'],
                ]);
            }

            return Http::response([], 404);
        });

        $this->actingAsVerified($this->administrator)
            ->get(route('knowledge.microsoft-365.browse', $this->connectionId))
            ->assertOk()
            ->assertSee('HR policies')
            ->assertSee('Contracts')
            ->assertSee('Policy.pdf')
            ->assertSee(route('knowledge.microsoft-365.download', [
                'connection' => $this->connectionId,
                'item_id' => 'file-id',
            ]), false);

        Http::assertSent(fn ($request) => $request->method() === 'GET'
            && str_contains($request->url(), 'graph.microsoft.com'));
        Http::assertSent(fn ($request) => $request->method() === 'POST'
            && str_contains($request->url(), 'login.microsoftonline.com/tenant-id/'));
    }

    public function test_browse_can_navigate_into_a_mapped_subfolder(): void
    {
        Http::fake(function ($request) {
            if (str_contains($request->url(), 'login.microsoftonline.com')) {
                return Http::response(['access_token' => 'graph-token']);
            }
            if (str_contains($request->url(), '/items/child-folder/children')) {
                return Http::response(['value' => [
                    ['id' => 'nested-file', 'name' => 'Agreement.pdf', 'file' => [], 'size' => 2048],
                ]]);
            }
            if (str_contains($request->url(), '/items/child-folder')) {
                return Http::response([
                    'id' => 'child-folder',
                    'name' => 'Contracts',
                    'folder' => ['childCount' => 1],
                    'parentReference' => ['id' => 'root-folder'],
                ]);
            }

            return Http::response([], 404);
        });

        $this->actingAsVerified($this->administrator)
            ->get(route('knowledge.microsoft-365.browse', [
                'connection' => $this->connectionId,
                'folder_id' => 'child-folder',
            ]))
            ->assertOk()
            ->assertSee('Contracts')
            ->assertSee('Agreement.pdf')
            ->assertSee(route('knowledge.microsoft-365.browse', [
                'connection' => $this->connectionId,
                'folder_id' => 'root-folder',
            ]), false);
    }

    public function test_download_redirects_only_to_a_safe_sharepoint_download_url(): void
    {
        $downloadUrl = 'https://tenant.sharepoint.com/download?token=short-lived';
        Http::fake(function ($request) use ($downloadUrl) {
            if (str_contains($request->url(), 'login.microsoftonline.com')) {
                return Http::response(['access_token' => 'graph-token']);
            }
            if (str_contains($request->url(), '/items/file-id/content')) {
                return Http::response('', 302, ['Location' => $downloadUrl]);
            }
            if (str_contains($request->url(), '/items/file-id')) {
                return Http::response([
                    'id' => 'file-id',
                    'name' => 'Policy.pdf',
                    'file' => [],
                    'parentReference' => ['id' => 'root-folder'],
                ]);
            }

            return Http::response([], 404);
        });

        $this->actingAsVerified($this->administrator)
            ->get(route('knowledge.microsoft-365.download', [
                'connection' => $this->connectionId,
                'item_id' => 'file-id',
            ]))
            ->assertRedirect($downloadUrl);
    }

    public function test_download_rejects_an_untrusted_redirect_host(): void
    {
        Http::fake(function ($request) {
            if (str_contains($request->url(), 'login.microsoftonline.com')) {
                return Http::response(['access_token' => 'graph-token']);
            }
            if (str_contains($request->url(), '/items/file-id/content')) {
                return Http::response('', 302, ['Location' => 'https://attacker.example/file']);
            }
            if (str_contains($request->url(), '/items/file-id')) {
                return Http::response([
                    'id' => 'file-id',
                    'name' => 'Policy.pdf',
                    'file' => [],
                    'parentReference' => ['id' => 'root-folder'],
                ]);
            }

            return Http::response([], 404);
        });

        $this->actingAsVerified($this->administrator)
            ->get(route('knowledge.microsoft-365.download', [
                'connection' => $this->connectionId,
                'item_id' => 'file-id',
            ]))
            ->assertRedirect()
            ->assertSessionHasErrors('sharepoint');

        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'attacker.example'));
    }

    public function test_browsing_cannot_escape_the_configured_folder(): void
    {
        Http::fake(function ($request) {
            if (str_contains($request->url(), 'login.microsoftonline.com')) {
                return Http::response(['access_token' => 'graph-token']);
            }
            if (str_contains($request->url(), '/items/outside-folder')) {
                return Http::response([
                    'id' => 'outside-folder',
                    'name' => 'Outside',
                    'folder' => [],
                    'parentReference' => ['id' => 'other-root'],
                ]);
            }
            if (str_contains($request->url(), '/items/other-root')) {
                return Http::response(['id' => 'other-root', 'name' => 'Other drive root', 'folder' => []]);
            }

            return Http::response([], 404);
        });

        $this->actingAsVerified($this->administrator)
            ->get(route('knowledge.microsoft-365.browse', [
                'connection' => $this->connectionId,
                'folder_id' => 'outside-folder',
            ]))
            ->assertRedirect()
            ->assertSessionHasErrors('sharepoint');

        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/children'));
    }

    public function test_browse_rejects_untrusted_pagination_urls(): void
    {
        Http::fake(function ($request) {
            if (str_contains($request->url(), 'login.microsoftonline.com')) {
                return Http::response(['access_token' => 'graph-token']);
            }
            if (str_contains($request->url(), '/items/root-folder/children')) {
                return Http::response([
                    'value' => [],
                    '@odata.nextLink' => 'https://attacker.example/collect-token',
                ]);
            }
            if (str_contains($request->url(), '/items/root-folder')) {
                return Http::response([
                    'id' => 'root-folder',
                    'name' => 'HR policies',
                    'folder' => [],
                ]);
            }

            return Http::response([], 404);
        });

        $this->actingAsVerified($this->administrator)
            ->get(route('knowledge.microsoft-365.browse', $this->connectionId))
            ->assertRedirect()
            ->assertSessionHasErrors('sharepoint');

        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'attacker.example'));
    }

    public function test_users_without_source_management_permission_cannot_browse_sharepoint(): void
    {
        $organization = Organization::firstOrFail();
        $reader = User::factory()->create([
            'status' => 'active',
            'active_organization_id' => $organization->id,
        ]);
        $reader->organizations()->attach($organization->id, ['scope' => 'organization']);
        $reader->givePermissionTo(Permission::firstOrCreate(['name' => 'knowledge.search', 'guard_name' => 'web']));
        Http::fake();

        $this->actingAsVerified($reader)
            ->get(route('knowledge.microsoft-365.browse', $this->connectionId))
            ->assertForbidden();

        Http::assertNothingSent();
    }
}
