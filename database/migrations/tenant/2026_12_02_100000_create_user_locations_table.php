<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Live location pings sent by the mobile app (history; the newest one per user is the "live" position). */
    public function up(): void
    {
        Schema::create('user_locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->float('accuracy')->nullable(); // metres
            $table->float('speed')->nullable(); // metres / second
            $table->float('heading')->nullable(); // degrees 0-360
            $table->unsignedTinyInteger('battery')->nullable(); // percent
            $table->timestamp('recorded_at')->useCurrent(); // when the phone captured the point
            $table->timestamps();

            $table->index(['user_id', 'recorded_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_locations');
    }
};
