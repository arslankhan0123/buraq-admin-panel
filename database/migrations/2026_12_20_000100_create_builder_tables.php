<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A dynamic "form" (people fill it in) or "report" (people run it with filters).
        Schema::create('dynamic_forms', function (Blueprint $table) {
            $table->id();
            $table->string('type', 10)->index(); // form | report
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('data_source')->nullable(); // reports: users | companies | sites
            $table->json('columns')->nullable();       // reports: columns shown in the result
            $table->string('status')->default('active');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // The inputs of a form, or the filters of a report.
        Schema::create('dynamic_fields', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dynamic_form_id')->constrained()->cascadeOnDelete();
            $table->string('key', 60);
            $table->string('label');
            $table->string('type', 20); // text textarea number email date select multiselect checkbox
            $table->boolean('required')->default(false);
            $table->string('placeholder')->nullable();
            $table->string('help')->nullable();
            $table->string('options_source', 10)->default('static'); // static | module
            $table->json('options')->nullable();                      // static: [{value,label}]
            $table->string('source_module')->nullable();              // module: users | companies | sites
            $table->boolean('only_active')->default(true);
            $table->string('filter_column')->nullable();              // reports only
            $table->string('filter_operator', 10)->nullable();        // reports only
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['dynamic_form_id', 'key']);
        });

        Schema::create('dynamic_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dynamic_form_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('data');
            $table->timestamps();

            $table->index(['dynamic_form_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dynamic_submissions');
        Schema::dropIfExists('dynamic_fields');
        Schema::dropIfExists('dynamic_forms');
    }
};
