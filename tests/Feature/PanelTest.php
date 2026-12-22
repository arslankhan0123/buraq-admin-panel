<?php

namespace Tests\Feature;

use App\Mail\UserCredentialsMail;
use App\Models\Company;
use App\Models\Role;
use App\Models\Setting;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PanelTest extends TestCase
{
    use RefreshDatabase;

    protected function admin(): User
    {
        $this->seed();

        return User::where('email', 'admin@buraq.test')->firstOrFail();
    }

    /** A role made by hand, like one created on the Roles page. */
    protected function makeRole(string $slug, array $permissions = []): Role
    {
        return Role::create(['slug' => $slug, 'name' => ucfirst($slug)]);
    }

    protected function loginAs(string $email, string $password): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('login.attempt'), ['email' => $email, 'password' => $password]);
    }

    public function test_seeder_creates_the_admin_with_the_same_credentials(): void
    {
        $admin = $this->admin();

        $this->assertSame('master_admin', $admin->role);
        $this->assertSame(1, User::count());
        // The master admin is the only role a fresh install has.
        $this->assertSame(['master_admin'], Role::pluck('slug')->all());

        $this->seed(); // idempotent
        $this->assertSame(1, User::count());

        $this->post(route('login.attempt'), ['email' => 'admin@buraq.test', 'password' => 'Admin@12345'])
            ->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin);
        $this->get(route('admin.dashboard'))->assertOk()->assertSee('Welcome');
    }

    public function test_no_tenant_tables_or_routes_exist(): void
    {
        foreach (['tenants', 'plans', 'tenant_user_directory'] as $table) {
            $this->assertFalse(\Schema::hasTable($table), "{$table} should not exist");
        }
        $this->assertEmpty(array_filter(
            array_map(fn ($r) => $r->getName(), iterator_to_array(\Route::getRoutes())),
            fn ($name) => $name && (str_starts_with($name, 'tenant.') || str_contains($name, 'tenants') || str_contains($name, 'plans')),
        ));
    }

    public function test_guests_are_redirected_and_bad_logins_fail(): void
    {
        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
        $this->get('/')->assertOk()->assertDontSee('tenant', false);
        $this->get(route('login'))->assertOk();

        $this->admin();
        $this->post(route('login.attempt'), ['email' => 'admin@buraq.test', 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_inactive_user_cannot_sign_in_and_is_signed_out(): void
    {
        $this->admin();
        $user = User::factory()->permitted(['companies.view'])->create(['email' => 'a@buraq.test', 'password' => 'user-pass-123', 'status' => 'inactive']);

        $this->post(route('login.attempt'), ['email' => 'a@buraq.test', 'password' => 'user-pass-123'])->assertSessionHasErrors('email');
        $this->assertGuest();

        $user->update(['status' => 'active']);
        $this->loginAs('a@buraq.test', 'user-pass-123');
        $this->get(route('admin.dashboard'))->assertOk();

        $user->update(['status' => 'inactive']);
        $this->app['auth']->forgetGuards();
        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
    }

    public function test_admin_manages_users_and_mail_is_sent(): void
    {
        Mail::fake();
        $this->makeRole('manager');
        $this->makeRole('staff');
        $this->loginAs($this->admin()->email, 'Admin@12345');

        $this->get(route('admin.users.index'))->assertOk();
        $this->post(route('admin.users.store'), [
            'name' => 'Sara', 'email' => 'sara@buraq.test', 'role' => 'manager', 'status' => 'active', 'password' => '', 'send_email' => 1,
        ])->assertRedirect(route('admin.users.index'))->assertSessionHasNoErrors();

        $sara = User::where('email', 'sara@buraq.test')->firstOrFail();
        $this->assertSame('manager', $sara->role);
        Mail::assertSent(UserCredentialsMail::class, fn ($m) => $m->hasTo('sara@buraq.test') && strlen($m->plainPassword) === 12);

        $this->post(route('admin.users.store'), ['name' => 'Dup', 'email' => 'sara@buraq.test', 'role' => 'staff', 'status' => 'active'])
            ->assertSessionHasErrors('email');
        $this->post(route('admin.users.store'), ['name' => 'Bad', 'email' => 'b@buraq.test', 'role' => 'owner', 'status' => 'active'])
            ->assertSessionHasErrors('role');

        $this->put(route('admin.users.update', $sara), ['name' => 'Sara K', 'email' => 'sara@buraq.test', 'role' => 'staff', 'status' => 'active'])
            ->assertSessionHasNoErrors();
        $this->assertSame('Sara K', $sara->fresh()->name);

        $this->delete(route('admin.users.destroy', $sara))->assertSessionHas('success');
        $this->assertModelMissing($sara);
    }

    public function test_master_admins_are_not_listed_but_everyone_else_is(): void
    {
        $this->makeRole('staff');
        $master = $this->admin();
        User::factory()->create(['name' => 'Second Master', 'email' => 'm2@buraq.test', 'role' => 'master_admin']);
        User::factory()->create(['name' => 'Plain Person', 'email' => 'plain@buraq.test', 'role' => 'staff']);
        $this->loginAs($master->email, 'Admin@12345');

        $this->get(route('admin.users.index'))->assertOk()
            ->assertSee('Plain Person')->assertDontSee('Second Master')->assertDontSee('m2@buraq.test')->assertDontSee($master->email);
        $this->get(route('admin.users.index', ['role' => 'master_admin']))->assertOk()->assertDontSee('Second Master');
        $this->get(route('admin.dashboard'))->assertOk()->assertSee('Plain Person')->assertDontSee('Second Master');
    }

    public function test_the_last_active_admin_and_own_account_are_protected(): void
    {
        $admin = $this->admin();
        $this->makeRole('staff');
        $this->loginAs($admin->email, 'Admin@12345');

        $this->delete(route('admin.users.destroy', $admin))->assertSessionHas('error');
        $this->assertModelExists($admin);

        $this->put(route('admin.users.update', $admin), ['name' => 'Master Admin', 'email' => $admin->email, 'role' => 'staff', 'status' => 'active'])
            ->assertSessionHas('error');
        $this->assertSame('master_admin', $admin->fresh()->role);
    }

    public function test_each_user_only_gets_the_permissions_they_were_given(): void
    {
        $this->admin();
        User::factory()->permitted(['companies.view', 'companies.create', 'companies.edit', 'sites.view'])->create(['email' => 'm@buraq.test', 'password' => 'user-pass-123']);
        User::factory()->permitted(['companies.view'])->create(['email' => 's@buraq.test', 'password' => 'user-pass-123']);

        $this->loginAs('m@buraq.test', 'user-pass-123');
        $this->get(route('admin.dashboard'))->assertOk();
        $this->get(route('admin.users.index'))->assertForbidden();
        $this->get(route('admin.settings.smtp'))->assertForbidden();
        $this->get(route('admin.locations.index'))->assertForbidden();
        $this->get(route('admin.sites.index'))->assertOk();
        $this->get(route('admin.sites.create'))->assertForbidden();
        $this->post(route('admin.companies.store'), ['name' => 'Acme', 'status' => 'active'])->assertRedirect(route('admin.companies.index'));
        $company = Company::firstOrFail();
        $this->put(route('admin.companies.update', $company), ['name' => 'Acme 2', 'status' => 'active'])->assertRedirect();
        $this->delete(route('admin.companies.destroy', $company))->assertForbidden(); // no companies.delete
        $this->assertModelExists($company);
        $this->get(route('admin.dashboard'))->assertSee('Companies')->assertDontSee('Live locations')->assertDontSee('Email (SMTP)');
        $this->post(route('logout'));

        $this->loginAs('s@buraq.test', 'user-pass-123');
        $this->get(route('admin.companies.index'))->assertOk()->assertDontSee('Add company');
        $this->get(route('admin.companies.show', $company))->assertOk();
        $this->post(route('admin.companies.store'), ['name' => 'Nope', 'status' => 'active'])->assertForbidden();
        $this->get(route('admin.sites.index'))->assertForbidden();
        $this->assertSame(1, Company::count());
        // own profile always works
        $this->get(route('admin.settings.profile'))->assertOk();
    }

    public function test_users_without_permissions_cannot_use_the_panel_and_revoking_logs_them_out(): void
    {
        $this->admin();
        $user = User::factory()->permitted(['companies.view'])->create(['email' => 'x@buraq.test', 'password' => 'user-pass-123']);
        
        $this->loginAs('x@buraq.test', 'user-pass-123');
        $this->get(route('admin.companies.index'))->assertOk();

        $user->update(['permissions' => []]); // everything is taken away
        $this->app['auth']->forgetGuards();
        $this->get(route('admin.companies.index'))->assertRedirect(route('login'));

        $this->post(route('login.attempt'), ['email' => 'x@buraq.test', 'password' => 'user-pass-123'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_roles_are_labels_and_permissions_are_set_per_user(): void
    {
        Mail::fake();
        $this->loginAs($this->admin()->email, 'Admin@12345');

        $this->get(route('admin.roles.index'))->assertOk()->assertSee('Master admin')->assertSee('System');
        $this->get(route('admin.roles.create'))->assertOk()->assertDontSee('name="permissions[]"', false);

        $this->post(route('admin.roles.store'), ['name' => 'Site Supervisor', 'description' => 'Field team'])
            ->assertRedirect(route('admin.roles.index'))->assertSessionHasNoErrors();
        $this->post(route('admin.roles.store'), ['name' => 'Site Supervisor'])->assertSessionHasErrors('name'); // names are unique
        $role = Role::where('name', 'Site Supervisor')->firstOrFail();
        $this->assertSame('site_supervisor', $role->slug);
        $this->assertFalse($role->is_system);

        // The user form has the role as a label and the permission boxes for this one user.
        $this->get(route('admin.users.create'))->assertOk()->assertSee('Site Supervisor')->assertSee('name="permissions[]"', false);
        $this->post(route('admin.users.store'), [
            'name' => 'Sara', 'email' => 'sara@buraq.test', 'role' => 'site_supervisor', 'status' => 'active', 'password' => 'user-pass-123',
            'permissions' => ['sites.edit', 'bogus.key', 'locations.view'], // sites.edit pulls in sites.view; unknown keys dropped
        ])->assertSessionHasNoErrors();
        $this->post(route('admin.users.store'), [
            'name' => 'Omar', 'email' => 'omar@buraq.test', 'role' => 'site_supervisor', 'status' => 'active', 'password' => 'user-pass-123',
            'permissions' => ['companies.view'],
        ])->assertSessionHasNoErrors();

        // Two users with the same role can have different permissions.
        $sara = User::where('email', 'sara@buraq.test')->firstOrFail();
        $omar = User::where('email', 'omar@buraq.test')->firstOrFail();
        $this->assertSame('Site Supervisor', $sara->roleLabel());
        $this->assertEqualsCanonicalizing(['sites.edit', 'sites.view', 'locations.view'], $sara->permissions);
        $this->assertSame(['companies.view'], $omar->permissions);
        $this->assertTrue($sara->hasPermission('sites.edit'));
        $this->assertFalse($omar->hasPermission('sites.edit'));
        $this->get(route('admin.users.edit', $sara))->assertOk()->assertSee('sites.edit');

        // Renaming the role keeps the users on it (the slug never changes).
        $this->put(route('admin.roles.update', $role), ['name' => 'Supervisor'])->assertSessionHasNoErrors();
        $this->assertSame('site_supervisor', $role->fresh()->slug);
        $this->assertSame('Supervisor', $sara->fresh()->roleLabel());
        $this->assertTrue($sara->fresh()->hasPermission('sites.edit'));

        // A role in use cannot be deleted; an unused one can.
        $this->delete(route('admin.roles.destroy', $role))->assertSessionHas('error');
        $this->assertModelExists($role);
        $sara->update(['role' => 'master_admin', 'permissions' => null]);
        $omar->update(['role' => 'master_admin', 'permissions' => null]);
        $this->delete(route('admin.roles.destroy', $role))->assertSessionHas('success');
        $this->assertModelMissing($role);

        // A master admin needs no permissions: none are stored for that role.
        $this->put(route('admin.users.update', $sara), ['name' => 'Sara', 'email' => 'sara@buraq.test', 'role' => 'master_admin', 'status' => 'active', 'permissions' => ['sites.view']])->assertSessionHasNoErrors();
        $this->assertNull($sara->fresh()->permissions);

        // Nobody can edit or delete the master admin role, and it is the only one that exists by default.
        $master = Role::where('slug', 'master_admin')->firstOrFail();
        $this->get(route('admin.roles.edit', $master))->assertForbidden();
        $this->put(route('admin.roles.update', $master), ['name' => 'Hacked'])->assertForbidden();
        $this->delete(route('admin.roles.destroy', $master))->assertForbidden();
        $this->assertSame(['master_admin'], Role::pluck('slug')->all());
    }

    public function test_a_non_master_cannot_escalate_privileges(): void
    {
        Mail::fake();
        $this->admin();
        $this->makeRole('small');
        $manager = User::factory()->permitted(['users.view', 'users.create', 'users.edit', 'users.delete', 'roles.view', 'roles.create', 'companies.view'])
            ->create(['email' => 'm@buraq.test', 'password' => 'user-pass-123']);
        $stronger = User::factory()->permitted(['companies.view', 'settings.smtp'])->create(['email' => 'big@buraq.test']);

        $this->loginAs('m@buraq.test', 'user-pass-123');

        // The master admin role is not on offer, and cannot be handed out anyway.
        $this->get(route('admin.users.create'))->assertOk()->assertSee('Small')->assertDontSee('Master admin');
        $this->post(route('admin.users.store'), ['name' => 'Evil', 'email' => 'e@buraq.test', 'role' => 'master_admin', 'status' => 'active'])->assertSessionHasErrors('role');

        // They can only hand out permissions they hold themselves.
        $this->post(route('admin.users.store'), ['name' => 'Ok', 'email' => 'ok@buraq.test', 'role' => 'small', 'status' => 'active',
            'permissions' => ['companies.view', 'settings.smtp', 'sites.delete']])->assertSessionHasNoErrors();
        $this->assertSame(['companies.view'], User::where('email', 'ok@buraq.test')->firstOrFail()->permissions);

        // cannot touch a user who can do more than they can, nor the master admin
        $this->get(route('admin.users.edit', $stronger))->assertForbidden();
        $this->delete(route('admin.users.destroy', $stronger))->assertForbidden();
        $admin = User::where('email', 'admin@buraq.test')->firstOrFail();
        $this->get(route('admin.users.edit', $admin))->assertForbidden();
        $this->put(route('admin.users.update', $admin), ['name' => 'x', 'email' => 'admin@buraq.test', 'role' => 'small', 'status' => 'inactive'])->assertForbidden();
        $this->delete(route('admin.users.destroy', $admin))->assertForbidden();
        $this->assertSame('master_admin', $admin->fresh()->role);
    }

    public function test_companies_and_sites_crud_has_no_limits(): void
    {
        $this->loginAs($this->admin()->email, 'Admin@12345');

        $this->get(route('admin.sites.create'))->assertRedirect(route('admin.companies.create'));

        for ($i = 1; $i <= 12; $i++) {
            $this->post(route('admin.companies.store'), ['name' => "Company {$i}", 'status' => 'active'])->assertSessionHasNoErrors();
        }
        $this->assertSame(12, Company::count());

        $company = Company::first();
        $this->post(route('admin.sites.store'), ['company_id' => $company->id, 'name' => 'Plant', 'status' => 'active'])->assertSessionHasNoErrors();
        $this->post(route('admin.sites.store'), ['company_id' => 999, 'name' => 'Ghost', 'status' => 'active'])->assertSessionHasErrors('company_id');

        $this->get(route('admin.companies.index'))->assertOk();
        $this->get(route('admin.companies.show', $company))->assertOk()->assertSee('Plant');
        $this->get(route('admin.sites.index'))->assertOk()->assertSee('Plant');
        $this->get(route('admin.companies.create'))->assertOk();
        $this->get(route('admin.sites.create'))->assertOk();
        $this->get(route('admin.companies.edit', $company))->assertOk();

        $this->delete(route('admin.companies.destroy', $company))->assertSessionHas('success');
        $this->assertSame(0, Site::count());
    }

    public function test_settings_profile_password_and_smtp(): void
    {
        Mail::fake();
        $admin = $this->admin();
        $this->loginAs($admin->email, 'Admin@12345');

        $this->get(route('admin.settings.profile'))->assertOk();
        $this->put(route('admin.settings.profile.update'), ['name' => 'Arslan', 'email' => 'admin@buraq.test', 'phone' => '0300'])->assertSessionHasNoErrors();
        $this->assertSame('Arslan', $admin->fresh()->name);

        $this->put(route('admin.settings.password'), ['current_password' => 'bad', 'password' => 'Another-pass-1', 'password_confirmation' => 'Another-pass-1'])
            ->assertSessionHasErrors('current_password');
        $this->put(route('admin.settings.password'), ['current_password' => 'Admin@12345', 'password' => 'Another-pass-1', 'password_confirmation' => 'Another-pass-1'])
            ->assertSessionHasNoErrors();

        $this->get(route('admin.settings.smtp'))->assertOk();
        $this->put(route('admin.settings.smtp.update'), [
            'smtp_host' => 'smtp.example.com', 'smtp_port' => 587, 'smtp_username' => 'u', 'smtp_password' => 'secret',
            'smtp_encryption' => 'tls', 'mail_from_address' => 'no-reply@example.com', 'mail_from_name' => 'Buraq',
        ])->assertSessionHasNoErrors();
        $this->assertSame('secret', Setting::get('smtp_password'));
        $this->assertNotSame('secret', Setting::where('key', 'smtp_password')->value('value'));

        $this->put(route('admin.settings.smtp.update'), [
            'smtp_host' => 'smtp.example.com', 'smtp_port' => 587, 'smtp_encryption' => 'tls', 'mail_from_address' => 'no-reply@example.com',
        ])->assertSessionHasNoErrors();
        $this->assertSame('secret', Setting::get('smtp_password')); // blank keeps the saved one
    }

    public function test_error_pages_use_the_app_theme(): void
    {
        $this->get('/no-such-page')->assertNotFound()->assertSee('Page not found')->assertSee('css/buraq.css', false);

        $this->admin();
        User::factory()->permitted(['companies.view'])->create(['email' => 's@buraq.test', 'password' => 'user-pass-123']);
        $this->loginAs('s@buraq.test', 'user-pass-123');
        $this->get(route('admin.users.index'))->assertForbidden()->assertSee('Access denied')->assertSee('Back to dashboard');

        // JSON clients still get JSON
        $this->getJson(route('admin.users.index'))->assertForbidden()->assertJsonStructure(['message']);
    }

    public function test_master_admin_role_logs_in_and_has_full_access(): void
    {
        $master = $this->admin();
        $this->assertTrue($master->isMasterAdmin());
        $this->assertTrue($master->hasPanelAccess());
        $this->assertSame('Master admin', $master->roleLabel());
        $this->assertEqualsCanonicalizing(User::allPermissions(), $master->permissionKeys());

        $this->loginAs($master->email, env('MASTER_ADMIN_PASSWORD', 'Admin@12345'))->assertRedirect(route('admin.dashboard'));
        foreach (['admin.users.index', 'admin.roles.index', 'admin.companies.index', 'admin.forms.index', 'admin.reports.index', 'admin.settings.smtp'] as $r) {
            $this->get(route($r))->assertOk();
        }
    }

    public function test_only_a_master_admin_can_create_master_admin_accounts(): void
    {
        Mail::fake();
        $master = $this->admin();
        // A user whose role allows every permission still is not a master admin.
        $almost = User::factory()->permitted(User::allPermissions(), 'Almost')->create(['email' => 'adm@buraq.test', 'password' => 'user-pass-123']);

        $this->loginAs('adm@buraq.test', 'user-pass-123')->assertRedirect(route('admin.dashboard'));
        $this->get(route('admin.users.create'))->assertOk()->assertDontSee('value="master_admin"', false);
        $this->post(route('admin.users.store'), ['name' => 'Boss', 'email' => 'boss@buraq.test', 'role' => 'master_admin', 'status' => 'active'])->assertSessionHasErrors('role');
        $this->get(route('admin.users.edit', $master))->assertForbidden();
        $this->put(route('admin.users.update', $master), ['name' => 'x', 'email' => $master->email, 'role' => $almost->role, 'status' => 'inactive'])->assertForbidden();
        $this->delete(route('admin.users.destroy', $master))->assertForbidden();
        $this->assertSame('master_admin', $master->fresh()->role);

        // A master admin can create another master admin and manage everyone else.
        $this->post(route('logout'));
        $this->loginAs($master->email, env('MASTER_ADMIN_PASSWORD', 'Admin@12345'));
        $this->get(route('admin.users.create'))->assertSee('value="master_admin"', false);
        $this->post(route('admin.users.store'), ['name' => 'Boss', 'email' => 'boss@buraq.test', 'role' => 'master_admin', 'status' => 'active'])->assertSessionHasNoErrors();
        $this->get(route('admin.users.edit', $almost))->assertOk();
    }

    public function test_the_last_active_master_admin_is_protected(): void
    {
        $master = $this->admin();
        $this->makeRole('admin');

        $this->loginAs($master->email, env('MASTER_ADMIN_PASSWORD', 'Admin@12345'));

        // Demoting or deactivating the only master admin is refused.
        $this->put(route('admin.users.update', $master), ['name' => 'Master Admin', 'email' => $master->email, 'role' => 'admin', 'status' => 'active'])->assertSessionHas('error');
        $this->put(route('admin.users.update', $master), ['name' => 'Master Admin', 'email' => $master->email, 'role' => 'master_admin', 'status' => 'inactive'])->assertSessionHas('error');
        $this->assertSame('master_admin', $master->fresh()->role);

        // With a second master admin, the first may be demoted.
        User::factory()->create(['email' => 'm2@buraq.test', 'role' => 'master_admin']);
        $this->put(route('admin.users.update', $master), ['name' => 'Master Admin', 'email' => $master->email, 'role' => 'admin', 'status' => 'active'])->assertSessionHasNoErrors();
        $this->assertSame('admin', $master->fresh()->role);
    }

    public function test_migration_promotes_the_first_admin_when_there_is_no_master(): void
    {
        $first = User::factory()->create(['role' => 'admin']);
        $second = User::factory()->create(['role' => 'admin']);

        (require database_path('migrations/2026_12_23_000100_promote_first_admin_to_master.php'))->up();

        $this->assertSame('master_admin', $first->fresh()->role);
        $this->assertSame('admin', $second->fresh()->role);

        // Running it again changes nothing.
        (require database_path('migrations/2026_12_23_000100_promote_first_admin_to_master.php'))->up();
        $this->assertSame('admin', $second->fresh()->role);
    }

    public function test_migrations_keep_the_access_of_existing_users_and_leave_permissions_on_the_user(): void
    {
        // Put the database back into the state of an install from before roles existed.
        \Schema::dropIfExists('roles');
        $now = now();
        $row = fn ($email, $role, $perms) => ['name' => $email, 'email' => $email, 'password' => 'x', 'role' => $role, 'status' => 'active', 'permissions' => $perms === null ? null : json_encode($perms), 'created_at' => $now, 'updated_at' => $now];
        \DB::table('users')->insert([
            $row('m@x.test', 'master_admin', null),
            $row('a@x.test', 'admin', null),
            $row('s1@x.test', 'staff', ['companies.view']),
            $row('s2@x.test', 'staff', ['companies.view']),
            $row('s3@x.test', 'staff', ['sites.view']),
        ]);

        (require database_path('migrations/2026_12_23_000300_create_roles_table.php'))->up();
        (require database_path('migrations/2026_12_23_000400_move_permissions_back_to_users.php'))->up();

        $this->assertTrue(\Schema::hasColumn('users', 'permissions'));
        $this->assertFalse(\Schema::hasColumn('roles', 'permissions'));
        $by = fn ($email) => User::where('email', $email)->firstOrFail();

        $this->assertTrue($by('m@x.test')->isMasterAdmin());
        $this->assertEqualsCanonicalizing(User::allPermissions(), $by('a@x.test')->permissionKeys()); // admin kept everything
        $this->assertSame(['companies.view'], $by('s1@x.test')->permissionKeys());
        $this->assertSame(['companies.view'], $by('s2@x.test')->permissionKeys());
        $this->assertSame(['sites.view'], $by('s3@x.test')->permissionKeys());
        $this->assertSame('Staff', $by('s1@x.test')->roleLabel());
        $this->assertTrue(Role::where('slug', 'master_admin')->value('is_system'));
    }

    public function test_maintenance_tab_runs_only_listed_commands_for_permitted_users(): void
    {
        $this->seed();
        $plain = User::factory()->permitted(['companies.view'])->create();
        $this->actingAs($plain)->get(route('admin.settings.maintenance'))->assertForbidden();
        $this->post(route('admin.settings.maintenance.run', 'view-clear'))->assertForbidden();

        $allowed = User::factory()->permitted(['settings.maintenance'])->create();
        $this->actingAs($allowed)->get(route('admin.settings.maintenance'))->assertOk()->assertSee('Clear everything')->assertSee('Run migrations');

        $this->post(route('admin.settings.maintenance.run', 'view-clear'))->assertRedirect(route('admin.settings.maintenance'))
            ->assertSessionHas('command_result.ok', true);
        $this->get(route('admin.settings.maintenance'))->assertSee('php artisan view:clear');
        $this->post(route('admin.settings.maintenance.run', 'migrate-status'))->assertSessionHas('command_result.ok', true);

        // anything not on the list is refused, including destructive commands
        foreach (['migrate:fresh', 'migrate-fresh', 'db:wipe', 'tinker', 'optimize:clear'] as $bad) {
            $this->post(route('admin.settings.maintenance.run', $bad))->assertNotFound();
        }

        // the master admin always has it
        $this->actingAs(User::where('email', 'admin@buraq.test')->first())->get(route('admin.settings.maintenance'))->assertOk();
    }
}
