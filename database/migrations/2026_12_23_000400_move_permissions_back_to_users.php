<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Permissions belong to each user, not to the role: a role is only a label.
     * Whatever a role granted so far is copied onto its users, so nobody loses access.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'permissions')) {
            Schema::table('users', function (Blueprint $table) {
                $table->json('permissions')->nullable()->after('status');
            });
        }

        if (Schema::hasColumn('roles', 'permissions')) {
            foreach (DB::table('roles')->where('is_system', false)->whereNotNull('permissions')->get(['slug', 'permissions']) as $role) {
                DB::table('users')->where('role', $role->slug)->update(['permissions' => $role->permissions]);
            }

            Schema::table('roles', function (Blueprint $table) {
                $table->dropColumn('permissions');
            });
        }
    }

    public function down(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->json('permissions')->nullable()->after('description');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('permissions');
        });
    }
};
