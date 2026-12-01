<?php

namespace Database\Seeders;

use App\Models\Plan;
use Illuminate\Database\Seeder;

class PlanSeeder extends Seeder
{
    public function run(): void
    {
        Plan::updateOrCreate(['slug' => 'unlimited'], [
            'name' => 'Unlimited', 'price' => 990, 'billing_cycle' => 'yearly', 'duration_days' => 365,
            'description' => 'Everything included. Unlimited users, companies and sites.',
            'max_users' => Plan::UNLIMITED, 'max_companies' => Plan::UNLIMITED, 'max_sites' => Plan::UNLIMITED,
            'features' => array_keys(Plan::FEATURES), 'is_active' => true,
        ]);
    }
}
