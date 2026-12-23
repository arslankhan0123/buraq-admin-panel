<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Support\SystemTimezone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TimezoneTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        SystemTimezone::apply('America/Edmonton');
        parent::tearDown();
    }

    public function test_default_is_america_edmonton_until_one_is_saved(): void
    {
        $this->assertSame('America/Edmonton', SystemTimezone::current());
        $this->assertNull(SystemTimezone::saved());
    }

    public function test_timezone_can_be_saved_applied_and_reset(): void
    {
        $this->seed();
        $admin = User::where('email', 'admin@buraq.test')->firstOrFail();

        $this->actingAs($admin)->get(route('admin.settings.timezone'))->assertOk()->assertSee('America/Edmonton')->assertSee('Save timezone');
        $this->put(route('admin.settings.timezone.update'), ['timezone' => 'Asia/Karachi'])->assertRedirect(route('admin.settings.timezone'));
        $this->assertSame('Asia/Karachi', Setting::get('timezone'));
        $this->assertSame('Asia/Karachi', SystemTimezone::current());

        SystemTimezone::apply();
        $this->assertSame('Asia/Karachi', config('app.timezone'));
        $this->assertSame('Asia/Karachi', now()->getTimezone()->getName());

        $this->put(route('admin.settings.timezone.update'), ['timezone' => 'Mars/Olympus'])->assertSessionHasErrors('timezone');
        $this->assertSame('Asia/Karachi', Setting::get('timezone'));

        $this->put(route('admin.settings.timezone.update'), ['reset' => 1])->assertRedirect();
        $this->assertNull(SystemTimezone::saved());
        $this->assertSame('America/Edmonton', SystemTimezone::current());
    }

    public function test_needs_the_company_settings_permission(): void
    {
        $user = User::factory()->permitted(['users.view'])->create();
        $this->actingAs($user)->get(route('admin.settings.timezone'))->assertForbidden();
    }
}
