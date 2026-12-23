<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A weekly runsheet: the same route is repeated every week.
        Schema::create('runsheets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name', 150);
            $table->text('notes')->nullable();
            $table->json('day_times')->nullable();   // {"1": {"start": "08:00", "end": "16:00"}, ... "7": {...}}  1 = Monday
            $table->timestamps();
        });

        Schema::create('runsheet_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('runsheet_id')->constrained()->cascadeOnDelete();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('day_of_week');   // 1 = Monday ... 7 = Sunday
            $table->string('tour_name', 150);
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
            $table->unsignedInteger('sequence')->default(1);
            $table->timestamps();
            $table->index(['runsheet_id', 'day_of_week', 'sequence']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('runsheet_entries');
        Schema::dropIfExists('runsheets');
    }
};
