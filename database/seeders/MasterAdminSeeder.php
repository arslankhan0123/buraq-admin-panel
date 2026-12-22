<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Creates (or updates) the master admin account (role master_admin).
 * Credentials come from .env: MASTER_ADMIN_NAME / _EMAIL / _PASSWORD.
 */
class MasterAdminSeeder extends Seeder
{
    public function run(): void
    {
        Role::master(); // the only role a fresh install starts with

        $email = env('MASTER_ADMIN_EMAIL', 'master_admin@buraq.com');
        $password = env('MASTER_ADMIN_PASSWORD', '@$Admin@12345$');

        User::updateOrCreate(
            ['email' => $email],
            [
                'name' => env('MASTER_ADMIN_NAME', 'Master Admin'),
                'password' => $password,
                'role' => User::ROLE_MASTER,
                'status' => 'active',
                'email_verified_at' => now(),
            ],
        );

        $this->command?->info("Master admin ready: {$email} / {$password}");
        $this->command?->warn('Change this password after your first login.');
    }
}
