<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per user per shift: the clock-in and (later) the clock-out, each with a place and a selfie.
        Schema::create('crew_shift_attendance', function (Blueprint $table) {
            $table->id();
            $table->foreignId('crew_shift_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->dateTime('clock_in_at');
            $table->dateTime('clock_out_at')->nullable();
            $table->decimal('clock_in_latitude', 10, 7)->nullable();
            $table->decimal('clock_in_longitude', 10, 7)->nullable();
            $table->decimal('clock_out_latitude', 10, 7)->nullable();
            $table->decimal('clock_out_longitude', 10, 7)->nullable();
            $table->string('clock_in_image')->nullable();
            $table->string('clock_out_image')->nullable();
            $table->string('status', 20)->default('active');      // active (clocked in) | completed (clocked out)
            $table->integer('manual_adjustment')->default(0);      // minutes an admin adds (or removes with a minus)
            $table->text('admin_note')->nullable();
            $table->timestamps();
            $table->unique(['crew_shift_id', 'user_id']);
            $table->index('clock_in_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crew_shift_attendance');
    }
};
