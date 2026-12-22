<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** "Multiple entries" inputs made before the single/multiple choice existed keep allowing many entries. */
    public function up(): void
    {
        DB::table('dynamic_fields')->where('type', 'group')->update(['multiple' => true]);
    }

    public function down(): void
    {
    }
};
