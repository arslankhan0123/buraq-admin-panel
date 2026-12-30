<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Company;
use App\Models\Site;
use App\Models\User;
use App\Models\UserLocation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MobileApiTest extends TestCase
{
    use RefreshDatabase;

    protected function makeUser(string $email = 'sara@buraq.test', string $role = 'staff', string $status = 'active'): User
    {
        return User::factory()->create([
            'name' => ucfirst(strtok($email, '@')), 'email' => $email, 'role' => $role, 'status' => $status, 'password' => 'user-pass-123',
        ]);
    }

    protected function login(string $email = 'sara@buraq.test', string $password = 'user-pass-123'): string
    {
        return $this->postJson('/api/login', ['email' => $email, 'password' => $password, 'device_name' => 'Pixel'])
            ->assertOk()->assertJsonPath('data.token_type', 'Bearer')->json('data.token');
    }

    public function test_user_logs_in_and_gets_a_token(): void
    {
        $this->makeUser();

        $response = $this->postJson('/api/login', ['email' => 'sara@buraq.test', 'password' => 'user-pass-123'])
            ->assertOk()
            ->assertJsonPath('data.user.email', 'sara@buraq.test')
            ->assertJsonPath('data.user.role', 'staff')
            ->assertJsonMissingPath('data.user.password');

        $this->assertMatchesRegularExpression('/^\d+\|.{48}$/', $response->json('data.token'));
        $this->assertSame(1, ApiToken::count());
        $this->assertNotSame($response->json('data.token'), ApiToken::first()->getRawOriginal('token'));
    }

    public function test_seeded_admin_can_log_in_to_the_api(): void
    {
        $this->seed();

        $this->postJson('/api/login', ['email' => 'admin@buraq.test', 'password' => 'Admin@12345'])
            ->assertOk()->assertJsonPath('data.user.role', 'master_admin');
    }

    public function test_wrong_credentials_and_unknown_users_are_rejected(): void
    {
        $this->makeUser();

        $this->postJson('/api/login', ['email' => 'sara@buraq.test', 'password' => 'nope'])
            ->assertStatus(401)->assertJsonPath('code', 'invalid_credentials');
        $this->postJson('/api/login', ['email' => 'ghost@buraq.test', 'password' => 'user-pass-123'])->assertStatus(401);
        $this->postJson('/api/login', [])->assertStatus(422);
    }

    public function test_inactive_users_cannot_log_in_or_use_an_existing_token(): void
    {
        $user = $this->makeUser();
        $token = $this->login();

        $this->withToken($token)->getJson('/api/profile/show')->assertOk();

        $user->update(['status' => 'inactive']);
        $this->withToken($token)->getJson('/api/profile/show')->assertStatus(403)->assertJsonPath('code', 'user_inactive');
        $this->postJson('/api/login', ['email' => 'sara@buraq.test', 'password' => 'user-pass-123'])
            ->assertStatus(403)->assertJsonPath('code', 'user_inactive');
    }

    public function test_protected_routes_need_a_valid_token(): void
    {
        $this->getJson('/api/profile/show')->assertStatus(401);
        $this->withToken('1|garbage')->getJson('/api/sites')->assertStatus(401);
        $this->withToken('not-a-token')->getJson('/api/companies')->assertStatus(401);
    }

    public function test_expired_tokens_are_rejected(): void
    {
        $this->makeUser();
        $token = $this->login();
        ApiToken::query()->update(['expires_at' => now()->subMinute()]);

        $this->withToken($token)->getJson('/api/profile/show')->assertStatus(401);
    }

    public function test_companies_and_sites_are_listed_and_searchable(): void
    {
        $this->makeUser();
        $company = Company::create(['name' => 'Acme Steel', 'city' => 'Lahore', 'status' => 'active']);
        Company::create(['name' => 'Globex Corp', 'status' => 'active']);
        Site::create(['company_id' => $company->id, 'name' => 'Acme Plant', 'status' => 'active']);
        $token = $this->login();

        $this->withToken($token)->getJson('/api/companies')->assertOk()->assertJsonPath('status', 'Success')->assertJsonPath('data.count', 2)->assertJsonCount(2, 'data.companies');
        $this->withToken($token)->getJson('/api/companies?search=steel')
            ->assertJsonCount(1, 'data.companies')->assertJsonPath('data.companies.0.name', 'Acme Steel')->assertJsonPath('data.companies.0.sites_count', 1);
        $this->withToken($token)->getJson("/api/companies/{$company->id}")->assertOk()->assertJsonPath('data.company.sites.0.name', 'Acme Plant');
        $this->withToken($token)->getJson('/api/companies/999')->assertStatus(404);

        $this->withToken($token)->getJson('/api/sites')
            ->assertOk()->assertJsonCount(1, 'data.sites')->assertJsonPath('data.sites.0.company.name', 'Acme Steel');
        $this->withToken($token)->getJson('/api/sites?search=plant')->assertJsonCount(1, 'data.sites');
        $this->withToken($token)->getJson('/api/sites?search=zzz')->assertJsonCount(0, 'data.sites');
        $this->withToken($token)->getJson('/api/sites/999')->assertStatus(404);
    }

    public function test_profile_can_be_viewed_and_updated(): void
    {
        $this->makeUser();
        $this->makeUser('omar@buraq.test');
        $token = $this->login();

        $this->withToken($token)->getJson('/api/profile/show')->assertOk()->assertJsonPath('data.profile.name', 'Sara');

        $this->withToken($token)->postJson('/api/profile/update', ['last_name' => 'Khan', 'phone' => '+92 300 1234567'])
            ->assertOk()->assertJsonPath('data.form.name', 'Sara Khan');
        $this->assertSame('+92 300 1234567', User::where('email', 'sara@buraq.test')->value('phone'));

        $this->withToken($token)->postJson('/api/profile/update', ['sign_in_email' => 'omar@buraq.test'])
            ->assertStatus(422)->assertJsonValidationErrors(['workerInfo.sign_in_email']);

        $this->withToken($token)->postJson('/api/profile/update', ['sign_in_email' => 'sara.k@buraq.test'])->assertOk();
        $this->postJson('/api/login', ['email' => 'sara.k@buraq.test', 'password' => 'user-pass-123'])->assertOk();
        $this->postJson('/api/login', ['email' => 'sara@buraq.test', 'password' => 'user-pass-123'])->assertStatus(401);
    }

    public function test_password_change_signs_out_other_devices(): void
    {
        $this->makeUser();
        $phone = $this->login();
        $tablet = $this->login();

        $this->withToken($phone)->putJson('/api/profile/password', ['current_password' => 'wrong', 'password' => 'new-password-1', 'password_confirmation' => 'new-password-1'])
            ->assertStatus(422);
        $this->withToken($phone)->putJson('/api/profile/password', ['current_password' => 'user-pass-123', 'password' => 'new-password-1', 'password_confirmation' => 'new-password-1'])
            ->assertOk();

        $this->withToken($phone)->getJson('/api/profile/show')->assertOk();
        $this->withToken($tablet)->getJson('/api/profile/show')->assertStatus(401);
        $this->postJson('/api/login', ['email' => 'sara@buraq.test', 'password' => 'new-password-1'])->assertOk();
    }

    public function test_logout_revokes_the_token(): void
    {
        $this->makeUser();
        $token = $this->login();

        $this->withToken($token)->postJson('/api/logout')->assertOk();
        $this->withToken($token)->getJson('/api/profile/show')->assertStatus(401);
    }

    public function test_location_updates_are_stored(): void
    {
        $sara = $this->makeUser();
        $token = $this->login();

        $this->withToken($token)->postJson('/api/location', ['latitude' => 31.5204, 'longitude' => 74.3587, 'accuracy' => 12.5, 'speed' => 3, 'battery' => 80])
            ->assertCreated()->assertJsonPath('data.location.latitude', 31.5204);
        $this->withToken($token)->postJson('/api/location', ['latitude' => 95, 'longitude' => 74])->assertStatus(422)->assertJsonValidationErrors('latitude');
        $this->withToken($token)->postJson('/api/location', ['longitude' => 74])->assertStatus(422);

        $this->withToken($token)->postJson('/api/location/batch', ['locations' => [
            ['latitude' => 31.53, 'longitude' => 74.36, 'recorded_at' => now()->subMinutes(30)->toIso8601String()],
            ['latitude' => 31.54, 'longitude' => 74.37, 'recorded_at' => now()->subMinutes(20)->toIso8601String()],
        ]])->assertCreated()->assertJsonPath('data.saved', 2);

        $this->assertSame(3, UserLocation::where('user_id', $sara->id)->count());

        // The time is the server's: whatever the phone sends as recorded_at is ignored
        $this->assertSame(0, UserLocation::where('recorded_at', '<', now()->subMinutes(5))->count());
        $this->withToken($token)->getJson('/api/location/latest')->assertOk()->assertJsonPath('data.location.latitude', 31.54);
    }

    public function test_admin_panel_shows_live_locations(): void
    {
        $this->seed();
        $sara = $this->makeUser();
        $this->makeUser('omar@buraq.test'); // never reports a position
        $token = $this->login();
        $this->withToken($token)->postJson('/api/location', ['latitude' => 31.5204, 'longitude' => 74.3587, 'battery' => 55])->assertCreated();

        $this->post(route('login.attempt'), ['email' => 'admin@buraq.test', 'password' => 'Admin@12345']);

        $this->get(route('admin.locations.index'))->assertOk()->assertSee('Live locations');
        $json = $this->getJson(route('admin.locations.data'))->assertOk()->assertJsonPath('online', 1);

        $byEmail = collect($json->json('users'))->keyBy('name');
        $this->assertSame(31.5204, $byEmail['Sara']['location']['latitude']);
        $this->assertTrue($byEmail['Sara']['location']['online']);
        $this->assertSame(55, $byEmail['Sara']['location']['battery']);
        $this->assertFalse($byEmail->has('Master Admin'), 'master admins are not listed');

        $this->getJson(route('admin.locations.trail', $sara->id))->assertOk()->assertJsonCount(1, 'points');
    }

    public function test_live_locations_page_needs_the_locations_permission(): void
    {
        $this->makeUser('app-only@buraq.test', 'staff');                       // no panel permissions at all
        User::factory()->permitted(['companies.view'])->create(['email' => 'viewer@buraq.test', 'password' => 'user-pass-123']);
        User::factory()->permitted(['locations.view'])->create(['email' => 'manager@buraq.test', 'password' => 'user-pass-123']);

        // can use the mobile API, but never the panel
        $this->postJson('/api/login', ['email' => 'app-only@buraq.test', 'password' => 'user-pass-123'])->assertOk();
        $this->post(route('login.attempt'), ['email' => 'app-only@buraq.test', 'password' => 'user-pass-123'])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post(route('login.attempt'), ['email' => 'viewer@buraq.test', 'password' => 'user-pass-123']);
        $this->get(route('admin.locations.index'))->assertForbidden();
        $this->getJson(route('admin.locations.data'))->assertForbidden();
        $this->post(route('logout'));

        $this->post(route('login.attempt'), ['email' => 'manager@buraq.test', 'password' => 'user-pass-123']);
        $this->get(route('admin.locations.index'))->assertOk();
    }

    public function test_every_response_uses_status_message_data(): void
    {
        $token = $this->login($this->makeUser()->email);

        $this->withToken($token)->getJson('/api/companies')->assertJsonStructure(['status', 'message', 'data' => ['count', 'companies', 'pagination']])->assertJsonPath('status', 'Success');
        $this->withToken($token)->getJson('/api/profile/show')->assertJsonStructure(['status', 'message', 'data' => ['profile']]);
        $this->withToken($token)->postJson('/api/logout')->assertOk()->assertJsonPath('status', 'Success')->assertJsonStructure(['status', 'message', 'data']);

        // Errors share one shape too.
        $this->getJson('/api/companies')->assertStatus(401)->assertJsonPath('status', 'Error')->assertJsonPath('code', 'unauthenticated');
        $this->postJson('/api/login', ['email' => 'nope'])->assertStatus(422)->assertJsonPath('status', 'Error')->assertJsonPath('code', 'validation_failed')->assertJsonStructure(['status', 'message', 'errors' => ['email']]);
        $this->makeUser('b@buraq.test');
        $token = $this->login('b@buraq.test');
        $this->withToken($token)->getJson('/api/companies/9999')->assertStatus(404)->assertJsonPath('status', 'Error')->assertJsonPath('code', 'not_found');
        $this->withToken($token)->getJson('/api/nothing-here')->assertStatus(404)->assertJsonPath('status', 'Error');
    }

    public function test_public_api_documentation_page_and_postman_download(): void
    {
        $this->get('/api/documentation')->assertOk()
            ->assertSee('Response format')->assertSee('/api/login', false)->assertSee('/api/forms/{id}/submissions', false)
            ->assertSee('Run report')->assertSee('Bearer token');

        config(['api_docs.enabled' => false]);
        $this->get('/api/documentation')->assertNotFound();
    }
}
