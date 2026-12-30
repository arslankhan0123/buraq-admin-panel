<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employee_profiles', function (Blueprint $table) {
            // worker info
            $table->string('preferred_language', 60)->nullable();
            $table->string('transportation', 60)->nullable();
            $table->string('emergency_contact_relationship', 60)->nullable();

            // payroll & banking
            $table->string('payment_method', 40)->nullable();
            $table->string('account_holder', 120)->nullable();
            $table->dateTime('bank_verified_at')->nullable();
            $table->foreignId('bank_verified_by')->nullable()->constrained('users')->nullOnDelete();

            // trades & safety
            $table->string('primary_trade', 80)->nullable();
            $table->string('trade_level', 60)->nullable();
            $table->json('skills')->nullable();
            $table->unsignedTinyInteger('experience_years')->nullable();
            $table->foreignId('project_site_id')->nullable()->constrained('sites')->nullOnDelete();
            $table->string('equipment_authorization', 80)->nullable();
            $table->string('site_orientation', 40)->nullable();
            $table->string('approved_by', 120)->nullable();

            // availability of each weekday: available | off
            foreach (['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'] as $day) {
                $table->string("availability_{$day}", 10)->nullable();
            }

            // office use
            $table->foreignId('supervisor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('pay_frequency', 40)->nullable();
            $table->string('employment_agreement_file')->nullable();
            $table->date('employment_agreement_signed_on')->nullable();
            $table->string('work_eligibility_status', 20)->nullable();
            $table->string('drivers_license_class', 40)->nullable();
        });

        Schema::create('employee_certificates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 160);
            $table->date('issued_on')->nullable();
            $table->date('expires_on')->nullable();
            $table->string('file_path')->nullable();
            $table->string('original_name')->nullable();
            $table->string('status', 20)->default('pending');   // pending | verified | rejected
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('verified_at')->nullable();
            $table->timestamps();
        });

        // Tools and protective equipment handed to a worker; a returned item stays as history.
        Schema::create('employee_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 160);
            $table->string('asset_id', 60)->nullable()->index();
            $table->date('issued_on');
            $table->string('condition', 40)->nullable();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('acknowledged_at')->nullable();     // the worker confirmed receiving it
            $table->string('acknowledged_via', 20)->nullable();  // app | panel
            $table->date('returned_on')->nullable();
            $table->string('return_condition', 40)->nullable();
            $table->string('return_notes', 500)->nullable();
            $table->timestamps();
        });

        // Who changed what on a profile. Bank and SIN values are never written here.
        Schema::create('employee_profile_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('tab', 20);
            $table->string('action', 200);
            $table->json('changes')->nullable();
            $table->string('source', 10)->default('panel');      // panel | app
            $table->timestamps();
            $table->index(['user_id', 'id']);
        });

        // Bank details and Office use now have their own permissions. Whoever could open profiles keeps both.
        DB::table('users')->whereNotNull('permissions')->orderBy('id')->each(function ($user) {
            $keys = json_decode($user->permissions, true);
            if (is_array($keys) && in_array('users.profile', $keys, true)) {
                DB::table('users')->where('id', $user->id)->update([
                    'permissions' => json_encode(array_values(array_unique([...$keys, 'users.payroll', 'users.hr']))),
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_profile_logs');
        Schema::dropIfExists('employee_items');
        Schema::dropIfExists('employee_certificates');

        Schema::table('employee_profiles', function (Blueprint $table) {
            foreach (['bank_verified_by', 'project_site_id', 'supervisor_id'] as $fk) {
                $table->dropConstrainedForeignId($fk);
            }
            $table->dropColumn(['preferred_language', 'transportation', 'emergency_contact_relationship', 'payment_method', 'account_holder',
                'bank_verified_at', 'primary_trade', 'trade_level', 'skills', 'experience_years', 'equipment_authorization', 'site_orientation',
                'approved_by', 'availability_mon', 'availability_tue', 'availability_wed', 'availability_thu', 'availability_fri', 'availability_sat',
                'availability_sun', 'pay_frequency', 'employment_agreement_file', 'employment_agreement_signed_on', 'work_eligibility_status', 'drivers_license_class']);
        });
    }
};
