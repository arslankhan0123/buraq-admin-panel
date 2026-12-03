<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Creates (or updates) the admin account.
 * Credentials come from .env: MASTER_ADMIN_NAME / _EMAIL / _PASSWORD.
 */
class MasterAdminSeeder extends Seeder
{
    public function run(): void
    {
        $email = env('MASTER_ADMIN_EMAIL', 'admin@buraq.test');
        $password = env('MASTER_ADMIN_PASSWORD', 'Admin@12345');

        User::updateOrCreate(
            ['email' => $email],
            [
                'name' => env('MASTER_ADMIN_NAME', 'Master Admin'),
                'password' => $password,
                'role' => User::ROLE_ADMIN,
                'status' => 'active',
                'email_verified_at' => now(),
            ],
        );

        $this->command?->info("Admin ready: {$email} / {$password}");
        $this->command?->warn('Change this password after your first login.');
    }
}
