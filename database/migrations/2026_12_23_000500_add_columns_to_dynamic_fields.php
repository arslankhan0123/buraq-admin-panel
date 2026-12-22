<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // "Multiple entries" inputs: the columns of each entry, [{key, label, type, required, options}].
        Schema::table('dynamic_fields', function (Blueprint $table) {
            $table->json('columns')->nullable()->after('options');
        });
    }

    public function down(): void
    {
        Schema::table('dynamic_fields', function (Blueprint $table) {
            $table->dropColumn('columns');
        });
    }
};
