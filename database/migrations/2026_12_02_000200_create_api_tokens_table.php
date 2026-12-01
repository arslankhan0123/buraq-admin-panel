<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Mobile API tokens. They live in the central database (tenant users live
     * in each tenant's own database), and every token is bound to exactly one
     * tenant, which is how an API request knows which database it may touch.
     */
    public function up(): void
    {
        Schema::create('api_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('tenant_user_id'); // users.id inside the tenant database
            $table->string('name')->default('mobile'); // device name
            $table->string('token', 64)->unique(); // sha256 of the plain token
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'tenant_user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_tokens');
    }
};
