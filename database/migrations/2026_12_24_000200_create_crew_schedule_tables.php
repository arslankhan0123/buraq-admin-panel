<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One schedule per crew per week (weeks start on Monday).
        Schema::create('crew_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('crew_id')->constrained()->cascadeOnDelete();
            $table->date('week_start_date');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['crew_id', 'week_start_date']);
        });

        Schema::create('crew_shifts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('crew_schedule_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20)->default('runsheet');                 // runsheet now; "site" later
            $table->foreignId('site_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('runsheet_id')->nullable()->constrained()->nullOnDelete();
            $table->date('date');
            $table->string('shift_name', 150)->default('Regular Shift');
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
            $table->timestamps();
            $table->index(['crew_schedule_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crew_shifts');
        Schema::dropIfExists('crew_schedules');
    }
};
