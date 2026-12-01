<?php

namespace Tests\Feature;

use App\Mail\TenantCredentialsMail;
use App\Mail\UserCredentialsMail;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\TenantScoped\Company;
use App\Models\TenantScoped\Site;
use App\Models\TenantScoped\TenantUser;
use App\Models\User;
use App\Support\Tenancy\TenantDatabaseManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class MultiTenancyTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        config(['tenancy.sqlite_path' => storage_path('framework/testing/tenants')]);
        File::deleteDirectory(config('tenancy.sqlite_path'));

        $this->seed();
        $this->admin = User::where('email', 'admin@buraq.test')->firstOrFail();
        Mail::fake();
    }

    protected function tearDown(): void
    {
        app(TenantDatabaseManager::class)->disconnect();
        File::deleteDirectory(storage_path('framework/testing/tenants'));
        parent::tearDown();
    }

    protected function createTenant(string $slug = 'acme', string $plan = 'unlimited', array $extra = []): Tenant
    {
        $this->actingAs($this->admin, 'web')->post(route('admin.tenants.store'), array_merge([
            'name' => ucfirst($slug).' Ltd',
            'slug' => $slug,
            'owner_name' => 'Owner '.$slug,
            'email' => "owner@{$slug}.test",
            'password' => 'secret-pass-1',
            'plan_id' => Plan::where('slug', $plan)->value('id'),
            'status' => 'active',
        ], $extra))->assertSessionHasNoErrors()->assertRedirect();

        auth('web')->logout();

        return Tenant::where('slug', $slug)->firstOrFail();
    }

    public function test_master_admin_is_seeded_and_can_log_in(): void
    {
        $this->post(route('login.attempt'), ['email' => 'admin@buraq.test', 'password' => 'Admin@12345'])
            ->assertRedirect(route('admin.dashboard'));

        $this->get(route('admin.dashboard'))->assertOk()->assertSee('Total tenants');
    }

    public function test_creating_a_tenant_provisions_its_own_database_and_emails_credentials(): void
    {
        $tenant = $this->createTenant();

        $this->assertSame('buraq_tenant_acme', $tenant->database);
        $this->assertFileExists(config('tenancy.sqlite_path').'/buraq_tenant_acme.sqlite');
        $this->assertNotNull($tenant->subscription_ends_at);

        Mail::assertSent(TenantCredentialsMail::class, fn ($m) => $m->hasTo('owner@acme.test')
            && $m->plainPassword === 'secret-pass-1' && $m->isNew);
    }

    public function test_updating_a_tenant_emails_the_new_details(): void
    {
        $tenant = $this->createTenant();

        $this->actingAs($this->admin, 'web')->put(route('admin.tenants.update', $tenant), [
            'name' => 'Acme Global',
            'owner_name' => 'New Owner',
            'email' => 'owner@acme.test',
            'password' => 'brand-new-pass',
            'plan_id' => $tenant->plan_id,
            'status' => 'active',
            'notify' => 1,
        ])->assertSessionHasNoErrors();

        Mail::assertSent(TenantCredentialsMail::class, fn ($m) => ! $m->isNew && $m->plainPassword === 'brand-new-pass');
        $this->assertSame('Acme Global', $tenant->fresh()->name);
    }

    public function test_tenant_data_is_isolated_per_database(): void
    {
        $acme = $this->createTenant('acme');
        $globex = $this->createTenant('globex');

        $this->post(route('login.attempt'), ['email' => 'owner@acme.test', 'password' => 'secret-pass-1'])
            ->assertRedirect(route('tenant.dashboard'));
        $this->post(route('tenant.companies.store'), ['name' => 'Acme Steel', 'status' => 'active'])->assertSessionHasNoErrors();
        $this->post(route('logout'));

        $this->post(route('login.attempt'), ['email' => 'owner@globex.test', 'password' => 'secret-pass-1'])
            ->assertRedirect(route('tenant.dashboard'));
        $this->get(route('tenant.companies.index'))->assertOk()->assertDontSee('Acme Steel');

        $db = app(TenantDatabaseManager::class);
        $this->assertSame(1, $db->run($acme, fn () => Company::count()));
        $this->assertSame(0, $db->run($globex, fn () => Company::count()));
    }

    public function test_tenant_can_manage_users_companies_and_sites(): void
    {
        $this->createTenant();
        $this->post(route('login.attempt'), ['email' => 'owner@acme.test', 'password' => 'secret-pass-1']);

        $this->get(route('tenant.dashboard'))->assertOk()->assertSee('Acme Ltd');

        $this->post(route('tenant.users.store'), [
            'name' => 'Ali', 'email' => 'ali@acme.test', 'role' => 'manager', 'status' => 'active',
            'password' => 'ali-password', 'send_email' => 1,
        ])->assertSessionHasNoErrors();
        Mail::assertSent(UserCredentialsMail::class, fn ($m) => $m->hasTo('ali@acme.test'));

        $this->post(route('tenant.companies.store'), ['name' => 'Acme Steel', 'city' => 'Lahore', 'status' => 'active'])
            ->assertSessionHasNoErrors();
        $companyId = Company::first()->id;

        $this->post(route('tenant.sites.store'), ['company_id' => $companyId, 'name' => 'Plant 1', 'status' => 'active'])
            ->assertSessionHasNoErrors();

        $this->assertSame(1, TenantUser::count());
        $this->assertSame(1, Site::count());

        $this->get(route('tenant.users.index'))->assertOk()->assertSee('ali@acme.test');
        $this->get(route('tenant.sites.index'))->assertOk()->assertSee('Plant 1');
        $this->get(route('tenant.companies.show', $companyId))->assertOk()->assertSee('Plant 1');
        $this->get(route('tenant.settings.profile'))->assertOk();
        $this->get(route('tenant.settings.smtp'))->assertOk();
    }

    public function test_plan_limits_are_enforced(): void
    {
        Plan::create([
            'name' => 'Tiny', 'slug' => 'tiny', 'price' => 1, 'billing_cycle' => 'monthly', 'duration_days' => 30,
            'max_users' => 1, 'max_companies' => 1, 'max_sites' => 1, 'features' => ['staff_login'], 'is_active' => true,
        ]);
        $this->createTenant('tiny', 'tiny'); // 1 company allowed
        $this->post(route('login.attempt'), ['email' => 'owner@tiny.test', 'password' => 'secret-pass-1']);

        $this->post(route('tenant.companies.store'), ['name' => 'One', 'status' => 'active'])->assertSessionHasNoErrors();
        $this->post(route('tenant.companies.store'), ['name' => 'Two', 'status' => 'active'])
            ->assertSessionHas('error');

        $this->assertSame(1, Company::count());
    }

    public function test_tenant_users_can_log_in_with_role_permissions(): void
    {
        $this->createTenant();
        $this->post(route('login.attempt'), ['email' => 'owner@acme.test', 'password' => 'secret-pass-1']);
        $this->post(route('tenant.users.store'), [
            'name' => 'Sara', 'email' => 'sara@acme.test', 'role' => 'staff', 'status' => 'active', 'password' => 'sara-password',
        ])->assertSessionHasNoErrors();
        $this->post(route('logout'));

        $this->post(route('login.attempt'), ['email' => 'sara@acme.test', 'password' => 'sara-password'])
            ->assertRedirect(route('tenant.dashboard'));

        $this->get(route('tenant.dashboard'))->assertOk()->assertSee('Sara');
        $this->get(route('tenant.companies.index'))->assertOk();
        $this->get(route('tenant.users.index'))->assertForbidden();
        $this->post(route('tenant.companies.store'), ['name' => 'X', 'status' => 'active'])->assertForbidden();
        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
    }

    public function test_expired_or_suspended_tenants_lose_access(): void
    {
        $tenant = $this->createTenant();
        $tenant->update(['subscription_ends_at' => now()->subDay()]);

        $this->post(route('login.attempt'), ['email' => 'owner@acme.test', 'password' => 'secret-pass-1']);
        $this->get(route('tenant.dashboard'))->assertRedirect(route('tenant.subscription'));
        $this->get(route('tenant.subscription'))->assertOk()->assertSee('expired');
        $this->post(route('logout'));

        $tenant->update(['status' => 'suspended', 'subscription_ends_at' => now()->addMonth()]);
        $this->post(route('login.attempt'), ['email' => 'owner@acme.test', 'password' => 'secret-pass-1'])
            ->assertSessionHasErrors('email');
    }

    public function test_unlimited_plan_has_no_limits(): void
    {
        $tenant = $this->createTenant();

        $this->assertSame(PHP_INT_MAX, $tenant->limit('users'));
        $this->assertSame('∞', $tenant->limitText('companies'));

        $this->post(route('login.attempt'), ['email' => 'owner@acme.test', 'password' => 'secret-pass-1']);
        foreach (range(1, 8) as $i) {
            $this->post(route('tenant.companies.store'), ['name' => "Company {$i}", 'status' => 'active'])
                ->assertSessionHasNoErrors()->assertSessionMissing('error');
        }
        $this->assertSame(8, Company::count());
        $this->get(route('tenant.dashboard'))->assertOk()->assertSee('∞');
    }

    public function test_tenants_cannot_open_the_master_panel(): void
    {
        $this->createTenant();
        $this->post(route('login.attempt'), ['email' => 'owner@acme.test', 'password' => 'secret-pass-1']);

        $this->get(route('admin.tenants.index'))->assertRedirect(route('login'));
    }

    public function test_deleting_a_tenant_drops_its_database(): void
    {
        $tenant = $this->createTenant();
        $path = config('tenancy.sqlite_path').'/buraq_tenant_acme.sqlite';
        $this->assertFileExists($path);

        $this->actingAs($this->admin, 'web')->delete(route('admin.tenants.destroy', $tenant))->assertRedirect();

        $this->assertFileDoesNotExist($path);
        $this->assertDatabaseMissing('tenants', ['id' => $tenant->id]);
    }

    public function test_admin_pages_render(): void
    {
        $tenant = $this->createTenant();
        $this->actingAs($this->admin, 'web');

        foreach ([
            route('admin.dashboard'), route('admin.tenants.index'), route('admin.tenants.create'),
            route('admin.tenants.show', $tenant), route('admin.tenants.edit', $tenant),
            route('admin.plans.index'), route('admin.plans.create'), route('admin.profile'),
        ] as $url) {
            $this->get($url)->assertOk();
        }
    }
}
