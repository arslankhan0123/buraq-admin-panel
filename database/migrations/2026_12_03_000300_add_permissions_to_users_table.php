<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->json('permissions')->nullable()->after('status');
        });

        // Existing managers and staff keep what their role used to allow.
        $presets = [
            'manager' => ['companies.view', 'companies.create', 'companies.edit', 'companies.delete', 'sites.view', 'sites.create', 'sites.edit', 'sites.delete', 'locations.view', 'forms.view', 'forms.submissions', 'reports.view', 'reports.submissions'],
            'staff' => ['companies.view', 'sites.view', 'forms.view', 'reports.view'],
        ];

        foreach ($presets as $role => $keys) {
            DB::table('users')->where('role', $role)->update(['permissions' => json_encode($keys)]);
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('permissions');
        });
    }
};
