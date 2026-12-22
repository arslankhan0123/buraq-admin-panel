<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Installs made before the "master_admin" role have no master admin.
     * The first admin (the one seeded at install time) becomes the master admin.
     */
    public function up(): void
    {
        if (DB::table('users')->where('role', 'master_admin')->exists()) {
            return;
        }

        $first = DB::table('users')->where('role', 'admin')->orderBy('id')->first();

        if ($first) {
            DB::table('users')->where('id', $first->id)->update(['role' => 'master_admin']);
        }
    }

    public function down(): void
    {
        DB::table('users')->where('role', 'master_admin')->update(['role' => 'admin']);
    }
};
