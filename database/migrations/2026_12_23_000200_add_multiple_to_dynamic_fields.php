<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // File inputs: false = one file, true = several files in one answer.
        Schema::table('dynamic_fields', function (Blueprint $table) {
            $table->boolean('multiple')->default(false)->after('required');
        });
    }

    public function down(): void
    {
        Schema::table('dynamic_fields', function (Blueprint $table) {
            $table->dropColumn('multiple');
        });
    }
};
