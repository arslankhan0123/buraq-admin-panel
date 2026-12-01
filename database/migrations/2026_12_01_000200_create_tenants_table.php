<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->string('name');                 // organisation name
            $table->string('slug')->unique();
            $table->string('owner_name');
            $table->string('email')->unique();      // tenant login email
            $table->string('password');
            $table->string('phone')->nullable();
            $table->string('database')->unique();   // tenant's own database
            $table->foreignId('plan_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status')->default('active'); // active | suspended
            $table->timestamp('subscription_starts_at')->nullable();
            $table->timestamp('subscription_ends_at')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        // Lets tenant staff log in from the single login form:
        // maps a staff email to the tenant whose database holds the account.
        Schema::create('tenant_user_directory', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('email')->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_user_directory');
        Schema::dropIfExists('tenants');
    }
};
