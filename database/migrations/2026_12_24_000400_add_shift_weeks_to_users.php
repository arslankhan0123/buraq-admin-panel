<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Per user: how many weeks back / ahead of the current week they may manage shifts (missing = unlimited). */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->json('shift_weeks')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('shift_weeks');
        });
    }
};
