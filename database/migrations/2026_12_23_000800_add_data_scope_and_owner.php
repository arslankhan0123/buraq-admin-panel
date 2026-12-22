<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * data_scope: per module "all" (default) or "own" records for a user.
     * created_by: who added the record, so "own" has something to compare with.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->json('data_scope')->nullable();
            $table->unsignedBigInteger('created_by')->nullable()->index();
        });

        foreach (['companies', 'sites'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->unsignedBigInteger('created_by')->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        foreach (['companies', 'sites', 'users'] as $name) {
            Schema::table($name, function (Blueprint $table) use ($name) {
                $table->dropColumn($name === 'users' ? ['data_scope', 'created_by'] : ['created_by']);
            });
        }
    }
};
