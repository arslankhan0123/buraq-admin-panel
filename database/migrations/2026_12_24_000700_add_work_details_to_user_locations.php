<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Every location point also remembers the crew, the shift, the site and whether the user was on shift. */
    public function up(): void
    {
        Schema::table('user_locations', function (Blueprint $table) {
            $table->foreignId('crew_id')->nullable()->after('user_id')->constrained('crews')->nullOnDelete();
            $table->foreignId('shift_id')->nullable()->after('crew_id')->constrained('crew_shifts')->nullOnDelete();
            $table->foreignId('site_id')->nullable()->after('shift_id')->constrained('sites')->nullOnDelete();
            $table->string('status', 20)->nullable()->after('battery'); // on_shift | not_clocked_in | off_shift

            $table->index(['crew_id', 'recorded_at']);
            $table->index(['shift_id', 'recorded_at']);
            $table->index('recorded_at');
        });
    }

    public function down(): void
    {
        Schema::table('user_locations', function (Blueprint $table) {
            $table->dropForeign(['crew_id']);
            $table->dropForeign(['shift_id']);
            $table->dropForeign(['site_id']);
            $table->dropIndex(['crew_id', 'recorded_at']);
            $table->dropIndex(['shift_id', 'recorded_at']);
            $table->dropIndex(['recorded_at']);
            $table->dropColumn(['crew_id', 'shift_id', 'site_id', 'status']);
        });
    }
};
