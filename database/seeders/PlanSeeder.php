<?php

namespace Database\Seeders;

use App\Models\Plan;
use Illuminate\Database\Seeder;

class PlanSeeder extends Seeder
{
    public function run(): void
    {
        $plans = [
            [
                'name' => 'Starter', 'slug' => 'starter', 'price' => 19, 'billing_cycle' => 'monthly', 'duration_days' => 30,
                'description' => 'For small teams getting started.',
                'max_users' => 3, 'max_companies' => 1, 'max_sites' => 3,
                'features' => ['staff_login'],
            ],
            [
                'name' => 'Business', 'slug' => 'business', 'price' => 49, 'billing_cycle' => 'monthly', 'duration_days' => 30,
                'description' => 'For growing businesses with several companies.',
                'max_users' => 15, 'max_companies' => 5, 'max_sites' => 25,
                'features' => ['staff_login', 'user_roles', 'smtp_settings', 'reports'],
            ],
            [
                'name' => 'Enterprise', 'slug' => 'enterprise', 'price' => 990, 'billing_cycle' => 'yearly', 'duration_days' => 365,
                'description' => 'Unlimited-feel limits and priority support.',
                'max_users' => 200, 'max_companies' => 50, 'max_sites' => 500,
                'features' => array_keys(Plan::FEATURES),
            ],
        ];

        foreach ($plans as $plan) {
            Plan::updateOrCreate(['slug' => $plan['slug']], $plan + ['is_active' => true]);
        }
    }
}
