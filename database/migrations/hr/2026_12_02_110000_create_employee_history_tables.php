<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_previous_employments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('company_name');
            $table->string('address')->nullable();
            $table->string('phone_number', 40)->nullable();
            $table->string('position');
            $table->boolean('is_administrative')->default(false);
            $table->string('employment_status', 80)->nullable();
            $table->string('office_department')->nullable();
            $table->decimal('salary', 12, 2)->nullable();
            $table->date('started_on')->nullable();
            $table->date('ended_on')->nullable();
            $table->string('probationary_period')->nullable();
            $table->string('regular_period')->nullable();
            $table->text('responsibilities')->nullable();
            $table->text('achievements')->nullable();
            $table->text('reason_for_leaving')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('employee_service_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('position');
            $table->string('office_department')->nullable();
            $table->string('employment_status', 80)->nullable();
            $table->boolean('is_administrative')->default(false);
            $table->date('started_on');
            $table->date('ended_on')->nullable();
            $table->text('responsibilities')->nullable();
            $table->text('remarks')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('employee_education_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('school_name');
            $table->string('education_level', 80);
            $table->string('degree_program')->nullable();
            $table->string('major')->nullable();
            $table->unsignedSmallInteger('year_started')->nullable();
            $table->unsignedSmallInteger('year_ended')->nullable();
            $table->unsignedSmallInteger('year_graduated')->nullable();
            $table->string('honors_awards')->nullable();
            $table->text('remarks')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_education_records');
        Schema::dropIfExists('employee_service_records');
        Schema::dropIfExists('employee_previous_employments');
    }
};
