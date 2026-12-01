<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\TenantScoped\Company;
use App\Models\TenantScoped\Site;
use App\Models\TenantScoped\TenantUser;
use App\Models\TenantScoped\UserLocation;
use App\Models\TenantUserDirectory;
use App\Models\User;
use App\Support\Tenancy\TenantDatabaseManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class MobileApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['tenancy.sqlite_path' => storage_path('framework/testing/tenants')]);
        File::deleteDirectory(config('tenancy.sqlite_path'));

        $this->seed();
        Mail::fake();
    }

    protected function tearDown(): void
    {
        app(TenantDatabaseManager::class)->disconnect();
        File::deleteDirectory(storage_path('framework/testing/tenants'));
        parent::tearDown();
    }

    /** Creates a tenant through the admin panel and a tenant user through the tenant panel. */
    protected function tenantWithUser(string $slug, string $email, string $role = 'staff'): Tenant
    {
        $admin = User::where('email', 'admin@buraq.test')->firstOrFail();

        $this->actingAs($admin, 'web')->post(route('admin.tenants.store'), [
            'name' => ucfirst($slug).' Ltd', 'slug' => $slug, 'owner_name' => 'Owner',
            'email' => "owner@{$slug}.test", 'password' => 'secret-pass-1',
            'plan_id' => Plan::where('slug', 'unlimited')->value('id'), 'status' => 'active',
        ])->assertSessionHasNoErrors();
        auth('web')->logout();

        $this->post(route('login.attempt'), ['email' => "owner@{$slug}.test", 'password' => 'secret-pass-1']);
        $this->post(route('tenant.users.store'), [
            'name' => ucfirst($slug).' User', 'email' => $email, 'role' => $role, 'status' => 'active', 'password' => 'user-pass-123',
        ])->assertSessionHasNoErrors();
        $this->post(route('logout'));

        return Tenant::where('slug', $slug)->firstOrFail();
    }

    protected function login(string $email, string $password = 'user-pass-123'): string
    {
        return $this->postJson('/api/login', ['email' => $email, 'password' => $password, 'device_name' => 'Pixel'])
            ->assertOk()->assertJsonPath('data.token_type', 'Bearer')->json('data.token');
    }

    protected function api(string $token): static
    {
        app(TenantDatabaseManager::class)->disconnect();

        return $this->withToken($token);
    }

    public function test_user_logs_in_from_their_tenant_database_and_gets_a_token(): void
    {
        $this->tenantWithUser('acme', 'sara@acme.test');

        $response = $this->postJson('/api/login', ['email' => 'sara@acme.test', 'password' => 'user-pass-123'])
            ->assertOk()
            ->assertJsonPath('data.user.email', 'sara@acme.test')
            ->assertJsonPath('data.user.tenant.slug', 'acme')
            ->assertJsonMissingPath('data.user.password');

        $this->assertMatchesRegularExpression('/^\d+\|.{48}$/', $response->json('data.token'));
        $this->assertSame(1, ApiToken::count());
        $this->assertNotSame($response->json('data.token'), ApiToken::first()->getRawOriginal('token'));
    }

    public function test_wrong_credentials_and_unknown_users_are_rejected(): void
    {
        $this->tenantWithUser('acme', 'sara@acme.test');

        $this->postJson('/api/login', ['email' => 'sara@acme.test', 'password' => 'nope'])
            ->assertStatus(401)->assertJsonPath('code', 'invalid_credentials');
        $this->postJson('/api/login', ['email' => 'ghost@acme.test', 'password' => 'user-pass-123'])
            ->assertStatus(401);
        // tenant owners / master admins are not mobile users
        $this->postJson('/api/login', ['email' => 'owner@acme.test', 'password' => 'secret-pass-1'])->assertStatus(401);
        $this->postJson('/api/login', [])->assertStatus(422);
    }

    public function test_protected_routes_need_a_valid_token(): void
    {
        $this->getJson('/api/profile')->assertStatus(401);
        $this->withToken('1|garbage')->getJson('/api/sites')->assertStatus(401);
        $this->withToken('not-a-token')->getJson('/api/companies')->assertStatus(401);
    }

    public function test_inactive_suspended_and_expired_accounts_are_blocked(): void
    {
        $tenant = $this->tenantWithUser('acme', 'sara@acme.test');
        $token = $this->login('sara@acme.test');

        $this->api($token)->getJson('/api/profile')->assertOk();

        $tenant->update(['subscription_ends_at' => now()->subDay()]);
        $this->api($token)->getJson('/api/profile')->assertStatus(402)->assertJsonPath('code', 'subscription_expired');
        $this->postJson('/api/login', ['email' => 'sara@acme.test', 'password' => 'user-pass-123'])->assertStatus(402);

        $tenant->update(['subscription_ends_at' => now()->addMonth(), 'status' => 'suspended']);
        $this->api($token)->getJson('/api/profile')->assertStatus(403)->assertJsonPath('code', 'tenant_suspended');

        $tenant->update(['status' => 'active']);
        app(TenantDatabaseManager::class)->run($tenant, fn () => TenantUser::where('email', 'sara@acme.test')->update(['status' => 'inactive']));
        $this->api($token)->getJson('/api/profile')->assertStatus(403)->assertJsonPath('code', 'user_inactive');
    }

    public function test_a_user_only_sees_data_from_their_own_tenant(): void
    {
        $acme = $this->tenantWithUser('acme', 'sara@acme.test');
        $globex = $this->tenantWithUser('globex', 'omar@globex.test');
        $db = app(TenantDatabaseManager::class);

        $acmeCompanyId = $db->run($acme, function () {
            $c = Company::create(['name' => 'Acme Steel', 'city' => 'Lahore', 'status' => 'active']);
            Site::create(['company_id' => $c->id, 'name' => 'Acme Plant', 'status' => 'active']);

            return $c->id;
        });
        $db->run($globex, function () {
            $c = Company::create(['name' => 'Globex Corp', 'status' => 'active']);
            Site::create(['company_id' => $c->id, 'name' => 'Globex HQ', 'status' => 'active']);
        });

        $sara = $this->login('sara@acme.test');
        $omar = $this->login('omar@globex.test');

        $this->api($sara)->getJson('/api/companies')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Acme Steel')->assertJsonPath('data.0.sites_count', 1);
        $this->api($sara)->getJson('/api/sites')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Acme Plant')->assertJsonPath('data.0.company.name', 'Acme Steel');
        $this->api($sara)->getJson("/api/companies/{$acmeCompanyId}")
            ->assertOk()->assertJsonPath('data.sites.0.name', 'Acme Plant');

        $this->api($omar)->getJson('/api/companies')->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Globex Corp');
        // Globex's company id 1 is a different row in Globex's own database than Acme's id 1
        $this->api($omar)->getJson("/api/companies/{$acmeCompanyId}")->assertJsonPath('data.name', 'Globex Corp');
        $this->api($omar)->getJson('/api/sites/999')->assertStatus(404);

        $this->api($sara)->getJson('/api/sites?search=plant')->assertJsonCount(1, 'data');
        $this->api($sara)->getJson('/api/sites?search=zzz')->assertJsonCount(0, 'data');
    }

    public function test_profile_can_be_viewed_and_updated(): void
    {
        $this->tenantWithUser('acme', 'sara@acme.test');
        $this->tenantWithUser('globex', 'omar@globex.test');
        $token = $this->login('sara@acme.test');

        $this->api($token)->getJson('/api/profile')->assertOk()->assertJsonPath('data.name', 'Acme User')->assertJsonPath('data.role', 'staff');

        $this->api($token)->putJson('/api/profile', ['name' => 'Sara Khan', 'phone' => '+92 300 1234567'])
            ->assertOk()->assertJsonPath('data.name', 'Sara Khan')->assertJsonPath('data.phone', '+92 300 1234567');

        // email taken by another tenant's user is rejected
        $this->api($token)->putJson('/api/profile', ['email' => 'omar@globex.test'])->assertStatus(422)->assertJsonValidationErrors('email');

        // changing email keeps login working through the central directory
        $this->api($token)->putJson('/api/profile', ['email' => 'sara.k@acme.test'])->assertOk();
        $this->assertTrue(TenantUserDirectory::where('email', 'sara.k@acme.test')->exists());
        $this->postJson('/api/login', ['email' => 'sara.k@acme.test', 'password' => 'user-pass-123'])->assertOk();
        $this->postJson('/api/login', ['email' => 'sara@acme.test', 'password' => 'user-pass-123'])->assertStatus(401);
    }

    public function test_password_change_signs_out_other_devices(): void
    {
        $this->tenantWithUser('acme', 'sara@acme.test');
        $phone = $this->login('sara@acme.test');
        $tablet = $this->login('sara@acme.test');

        $this->api($phone)->putJson('/api/profile/password', ['current_password' => 'wrong', 'password' => 'new-password-1', 'password_confirmation' => 'new-password-1'])
            ->assertStatus(422);
        $this->api($phone)->putJson('/api/profile/password', ['current_password' => 'user-pass-123', 'password' => 'new-password-1', 'password_confirmation' => 'new-password-1'])
            ->assertOk();

        $this->api($phone)->getJson('/api/profile')->assertOk();
        $this->api($tablet)->getJson('/api/profile')->assertStatus(401);
        $this->postJson('/api/login', ['email' => 'sara@acme.test', 'password' => 'new-password-1'])->assertOk();
    }

    public function test_logout_revokes_the_token(): void
    {
        $this->tenantWithUser('acme', 'sara@acme.test');
        $token = $this->login('sara@acme.test');

        $this->api($token)->postJson('/api/logout')->assertOk();
        $this->api($token)->getJson('/api/profile')->assertStatus(401);
    }

    public function test_location_updates_are_stored_in_the_tenants_own_database(): void
    {
        $acme = $this->tenantWithUser('acme', 'sara@acme.test');
        $globex = $this->tenantWithUser('globex', 'omar@globex.test');
        $token = $this->login('sara@acme.test');

        $this->api($token)->postJson('/api/location', ['latitude' => 31.5204, 'longitude' => 74.3587, 'accuracy' => 12.5, 'speed' => 3, 'battery' => 80])
            ->assertCreated()->assertJsonPath('data.latitude', 31.5204);
        $this->api($token)->postJson('/api/location', ['latitude' => 95, 'longitude' => 74])->assertStatus(422)->assertJsonValidationErrors('latitude');
        $this->api($token)->postJson('/api/location', ['longitude' => 74])->assertStatus(422);

        $this->api($token)->postJson('/api/location/batch', ['locations' => [
            ['latitude' => 31.53, 'longitude' => 74.36, 'recorded_at' => now()->subMinutes(30)->toIso8601String()],
            ['latitude' => 31.54, 'longitude' => 74.37, 'recorded_at' => now()->subMinutes(20)->toIso8601String()],
        ]])->assertCreated()->assertJsonPath('data.saved', 2);

        $db = app(TenantDatabaseManager::class);
        $this->assertSame(3, $db->run($acme, fn () => UserLocation::count()));
        $this->assertSame(0, $db->run($globex, fn () => UserLocation::count()));

        // "latest" is by device time, not by insert order
        $this->api($token)->getJson('/api/location/latest')->assertOk()->assertJsonPath('data.latitude', 31.5204);
    }

    public function test_admin_panel_shows_live_locations_for_the_tenant(): void
    {
        $acme = $this->tenantWithUser('acme', 'sara@acme.test');
        $this->tenantWithUser('globex', 'omar@globex.test');

        $sara = $this->login('sara@acme.test');
        $omar = $this->login('omar@globex.test');
        $this->api($sara)->postJson('/api/location', ['latitude' => 31.5204, 'longitude' => 74.3587, 'battery' => 55])->assertCreated();
        $this->api($omar)->postJson('/api/location', ['latitude' => 24.8607, 'longitude' => 67.0011])->assertCreated();

        // Acme's owner sees Sara on the map, never Globex's Omar.
        app(TenantDatabaseManager::class)->disconnect();
        $this->post(route('login.attempt'), ['email' => 'owner@acme.test', 'password' => 'secret-pass-1']);

        $this->get(route('tenant.locations.index'))->assertOk()->assertSee('Live locations');
        $json = $this->getJson(route('tenant.locations.data'))->assertOk()
            ->assertJsonPath('online', 1)
            ->assertJsonCount(1, 'users')
            ->assertJsonPath('users.0.name', 'Acme User')
            ->assertJsonPath('users.0.location.latitude', 31.5204)
            ->assertJsonPath('users.0.location.online', true)
            ->assertJsonPath('users.0.location.battery', 55);
        $this->assertStringNotContainsString('24.8607', $json->getContent());

        $userId = $json->json('users.0.id');
        $this->getJson(route('tenant.locations.trail', $userId))->assertOk()->assertJsonCount(1, 'points');
    }

    public function test_live_locations_page_is_limited_to_admins_and_managers(): void
    {
        $this->tenantWithUser('acme', 'sara@acme.test', 'staff');

        $this->post(route('login.attempt'), ['email' => 'sara@acme.test', 'password' => 'user-pass-123']);
        $this->get(route('tenant.locations.index'))->assertForbidden();
        $this->getJson(route('tenant.locations.data'))->assertForbidden();
    }
}
