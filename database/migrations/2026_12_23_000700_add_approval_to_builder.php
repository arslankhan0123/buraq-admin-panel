<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Forms whose answers wait for somebody to approve or deny them.
        Schema::table('dynamic_forms', function (Blueprint $table) {
            $table->boolean('needs_approval')->default(false)->after('status');
        });

        // Who fills an input in: the person submitting ("user") or the person deciding ("approver").
        Schema::table('dynamic_fields', function (Blueprint $table) {
            $table->string('filled_by', 10)->default('user')->after('required');
        });

        Schema::table('dynamic_submissions', function (Blueprint $table) {
            $table->string('status', 10)->nullable()->after('data')->index(); // pending | approved | denied; null = no approval needed
            $table->foreignId('reviewed_by')->nullable()->after('status')->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable()->after('reviewed_by');
            $table->text('review_note')->nullable()->after('reviewed_at');
        });
    }

    public function down(): void
    {
        Schema::table('dynamic_submissions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropIndex(['status']);
            $table->dropColumn(['status', 'reviewed_at', 'review_note']);
        });
        Schema::table('dynamic_fields', fn (Blueprint $table) => $table->dropColumn('filled_by'));
        Schema::table('dynamic_forms', fn (Blueprint $table) => $table->dropColumn('needs_approval'));
    }
};
