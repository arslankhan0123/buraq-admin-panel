<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per user holding the HR details entered on the employee profile page.
        Schema::create('employee_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();

            // personal & contact
            $table->string('first_name', 80)->nullable();
            $table->string('last_name', 80)->nullable();
            $table->string('designation', 120)->nullable();
            $table->date('dob')->nullable();
            $table->text('sin')->nullable(); // encrypted
            $table->string('phone', 40)->nullable();
            $table->string('personal_email', 190)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('city', 80)->nullable();
            $table->string('province', 80)->nullable();
            $table->string('postal_code', 20)->nullable();

            // emergency contact
            $table->string('emergency_contact_name', 120)->nullable();
            $table->string('emergency_contact_phone', 40)->nullable();

            // office
            $table->string('employment_type', 40)->nullable();
            $table->date('start_date')->nullable();
            $table->string('job_position', 120)->nullable();
            $table->string('wage', 60)->nullable();
            $table->string('hiring_manager_name', 120)->nullable();
            $table->text('office_notes')->nullable();

            // availability
            $table->date('availability_date')->nullable();
            $table->string('willing_hours', 60)->nullable();
            $table->string('unable_hours', 60)->nullable();
            $table->string('unable_days', 120)->nullable();

            // banking
            $table->string('bank_name', 120)->nullable();
            $table->string('institution_number', 40)->nullable();
            $table->string('transit_number', 40)->nullable();
            $table->text('account_number')->nullable(); // encrypted
            $table->string('bank_address', 255)->nullable();
            $table->string('interac_email', 190)->nullable();
            $table->string('void_cheque_file')->nullable();

            // licenses & certifications
            $table->string('security_license_number', 80)->nullable();
            $table->date('security_license_expiry')->nullable();
            $table->string('security_license_file')->nullable();
            $table->string('drivers_license_number', 80)->nullable();
            $table->date('drivers_license_expiry')->nullable();
            $table->string('drivers_license_file')->nullable();
            $table->string('work_eligibility_number', 80)->nullable();
            $table->date('work_eligibility_expiry')->nullable();
            $table->string('work_eligibility_file')->nullable();
            $table->string('first_aid_training', 40)->nullable();
            $table->string('criminal_record_check', 40)->nullable();
            $table->text('other_certificates')->nullable();
            $table->string('other_documents_file')->nullable();

            // offer letter
            $table->string('offer_job_title', 120)->nullable();
            $table->date('offer_joining_date')->nullable();
            $table->string('offer_salary', 60)->nullable();
            $table->longText('offer_description')->nullable();

            $table->timestamps();
        });

        Schema::create('pay_slips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('month');
            $table->unsignedSmallInteger('year');
            $table->string('file_path');
            $table->string('original_name')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Templates the company hands out (e.g. TD1) and what each user sent back.
        Schema::create('tax_documents', function (Blueprint $table) {
            $table->id();
            $table->string('type', 120)->unique();
            $table->string('file_path')->nullable();
            $table->string('original_name')->nullable();
            $table->timestamps();
        });

        Schema::create('tax_document_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tax_document_id')->constrained('tax_documents')->cascadeOnDelete();
            $table->string('document_path');
            $table->string('original_name')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'tax_document_id']);
        });

        Schema::create('policies', function (Blueprint $table) {
            $table->id();
            $table->string('title', 160);
            $table->text('description')->nullable();
            $table->string('document')->nullable();
            $table->string('original_name')->nullable();
            $table->string('status', 20)->default('active');
            $table->timestamps();
        });

        Schema::create('policy_signatures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('policy_id')->constrained()->cascadeOnDelete();
            $table->date('signed_on');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'policy_id']);
        });

        Schema::create('orientation_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title', 160);
            $table->unsignedTinyInteger('score')->nullable();
            $table->boolean('passed')->default(false);
            $table->dateTime('attempted_at');
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['orientation_attempts', 'policy_signatures', 'policies', 'tax_document_submissions', 'tax_documents', 'pay_slips', 'employee_profiles'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
