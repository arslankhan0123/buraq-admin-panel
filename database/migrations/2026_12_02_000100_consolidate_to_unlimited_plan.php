<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Collapses the plan list down to a single "Unlimited" plan (limits of 0 = unlimited).
 * The old Enterprise plan is converted in place so existing subscriptions keep their dates.
 */
return new class extends Migration
{
    public function up(): void
    {
        $features = json_encode(['smtp_settings', 'user_roles', 'staff_login', 'reports', 'priority_support']);
        $values = [
            'name' => 'Unlimited', 'slug' => 'unlimited',
            'description' => 'Everything included. Unlimited users, companies and sites.',
            'max_users' => 0, 'max_companies' => 0, 'max_sites' => 0,
            'features' => $features, 'is_active' => true, 'updated_at' => now(),
        ];

        $keep = DB::table('plans')->where('slug', 'unlimited')->first()
            ?? DB::table('plans')->where('slug', 'enterprise')->first();

        if ($keep) {
            DB::table('plans')->where('id', $keep->id)->update($values);
            $keepId = $keep->id;
        } else {
            $keepId = DB::table('plans')->insertGetId($values + [
                'price' => 990, 'billing_cycle' => 'yearly', 'duration_days' => 365, 'created_at' => now(),
            ]);
        }

        DB::table('tenants')->where('plan_id', '!=', $keepId)->update(['plan_id' => $keepId]);
        DB::table('plans')->where('id', '!=', $keepId)->delete();
    }

    public function down(): void
    {
        // Intentionally irreversible: the removed plans cannot be reconstructed.
    }
};
