<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_landing_page_has_admin_login_button(): void
    {
        $this->seed();

        $this->get('/')
            ->assertOk()
            ->assertSee('Admin Panel Login')
            ->assertSee(route('login'));
    }

    public function test_there_is_no_register_route(): void
    {
        $this->get('/register')->assertNotFound();
        $this->post('/register')->assertNotFound();
    }
}
