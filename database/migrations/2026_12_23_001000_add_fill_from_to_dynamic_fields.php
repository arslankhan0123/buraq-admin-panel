<?php

use Illuminate\Database\Migrations\Migration;

// Not needed any more: the location follows the company automatically on the fill page.
// Kept (empty) so databases that already ran it stay consistent.
return new class extends Migration
{
    public function up(): void {}

    public function down(): void {}
};
