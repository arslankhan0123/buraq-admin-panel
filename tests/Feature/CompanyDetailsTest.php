<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Support\CompanyProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CompanyDetailsTest extends TestCase
{
    use RefreshDatabase;

    protected function admin(): User
    {
        $this->seed();

        return User::where('email', 'admin@buraq.test')->firstOrFail();
    }

    protected function payload(array $over = []): array
    {
        return array_merge([
            'company_name' => 'Elite Guard Services', 'company_legal_name' => 'Elite Guard (Pvt) Ltd', 'company_email' => 'info@eliteguard.test',
            'company_phone' => '+92 42 1234567', 'company_website' => 'https://eliteguard.test', 'company_city' => 'Lahore', 'company_country' => 'Pakistan',
            'company_about' => "Security\nservices.",
        ], $over);
    }

    public function test_company_details_are_saved_and_shown(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.settings.company'))->assertOk()->assertSee('Company details')->assertSee('Favicon');

        $this->put(route('admin.settings.company.update'), $this->payload())->assertRedirect(route('admin.settings.company'))->assertSessionHasNoErrors();
        $this->assertSame('Elite Guard Services', Setting::get('company_name'));
        $this->assertSame('Lahore', Setting::get('company_city'));

        $this->get(route('admin.settings.company'))->assertSee('Elite Guard (Pvt) Ltd')->assertSee('info@eliteguard.test');
        // the name replaces the application name in the panel and on the login page
        $this->get(route('admin.dashboard'))->assertSee('Elite Guard Services');
        $this->post(route('logout'));
        $this->get(route('login'))->assertSee('Elite Guard Services');
    }

    public function test_validation_and_clearing_a_field(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->put(route('admin.settings.company.update'), $this->payload(['company_name' => '']))->assertSessionHasErrors('company_name');
        $this->put(route('admin.settings.company.update'), $this->payload(['company_email' => 'nope', 'company_website' => 'not a url']))->assertSessionHasErrors(['company_email', 'company_website']);

        $this->put(route('admin.settings.company.update'), $this->payload());
        $this->put(route('admin.settings.company.update'), $this->payload(['company_phone' => '', 'company_city' => '']))->assertSessionHasNoErrors();
        $this->assertNull(Setting::get('company_phone'));
        CompanyProfile::forget();
        $this->assertSame('Elite Guard Services', CompanyProfile::name());
    }

    public function test_logo_and_favicon_upload_replace_and_remove(): void
    {
        Storage::fake();
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('brand.logo'))->assertNotFound();

        $this->put(route('admin.settings.company.update'), $this->payload([
            'company_logo' => UploadedFile::fake()->image('logo.png', 200, 100),
            'company_favicon' => UploadedFile::fake()->image('fav.png', 64, 64),
        ]))->assertSessionHasNoErrors();

        $logo = Setting::get('company_logo');
        $this->assertStringStartsWith('branding/logo-', $logo);
        Storage::assertExists($logo);
        Storage::assertExists(Setting::get('company_favicon'));

        // public, so the login page can show it
        $this->post(route('logout'));
        $this->get(route('brand.logo'))->assertOk()->assertHeader('Cache-Control', 'max-age=86400, public');
        $this->get(route('brand.favicon'))->assertOk();
        $this->get(route('login'))->assertSee(route('brand.logo'), false)->assertSee(route('brand.favicon'), false);

        // replacing deletes the old file
        $this->actingAs($admin)->put(route('admin.settings.company.update'), $this->payload(['company_logo' => UploadedFile::fake()->image('new.jpg', 100, 100)]))->assertSessionHasNoErrors();
        Storage::assertMissing($logo);
        $this->assertNotSame($logo, Setting::get('company_logo'));

        // removing
        $fav = Setting::get('company_favicon');
        $this->put(route('admin.settings.company.update'), $this->payload(['remove_favicon' => 1]))->assertSessionHasNoErrors();
        Storage::assertMissing($fav);
        $this->assertNull(Setting::get('company_favicon'));
        $this->assertNotNull(Setting::get('company_logo'));
    }

    public function test_bad_files_are_refused(): void
    {
        Storage::fake();
        $admin = $this->admin();
        $this->actingAs($admin)->put(route('admin.settings.company.update'), $this->payload([
            'company_logo' => UploadedFile::fake()->create('logo.svg', 10, 'image/svg+xml'),
            'company_favicon' => UploadedFile::fake()->create('evil.php', 10, 'text/x-php'),
        ]))->assertSessionHasErrors(['company_logo', 'company_favicon']);
        $this->put(route('admin.settings.company.update'), $this->payload(['company_logo' => UploadedFile::fake()->image('big.png')->size(3000)]))->assertSessionHasErrors('company_logo');
    }

    public function test_tab_needs_the_company_permission(): void
    {
        $this->seed();
        $plain = User::factory()->permitted(['companies.view'])->create();
        $this->actingAs($plain)->get(route('admin.settings.company'))->assertForbidden();
        $this->put(route('admin.settings.company.update'), $this->payload())->assertForbidden();
        $this->get(route('admin.settings.profile'))->assertOk()->assertDontSee('Company details');

        $allowed = User::factory()->permitted(['settings.company'])->create();
        $this->actingAs($allowed)->get(route('admin.settings.company'))->assertOk();
        $this->get(route('admin.settings.profile'))->assertSee('Company details');
    }
}
