<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('positions', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->string('employee_no', 20)->unique();     // EMP-2026-0001
            $table->string('biometric_id', 30)->nullable()->unique(); // ID enrolled in the time clock
            $table->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete(); // login account
            $table->string('last_name', 100);
            $table->string('first_name', 100);
            $table->string('middle_name', 100)->nullable();
            $table->string('suffix', 10)->nullable();
            $table->date('birthdate')->nullable();
            $table->string('sex', 10);
            $table->string('civil_status', 20)->nullable();
            $table->string('address')->nullable();
            $table->string('contact_no', 30)->nullable();
            $table->string('email')->nullable();
            $table->string('photo_path')->nullable();
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('position_id')->nullable()->constrained()->nullOnDelete();
            $table->string('employment_status', 20)->index();
            $table->date('date_hired');
            $table->date('date_separated')->nullable();
            // Government and bank numbers are stored encrypted (Laravel "encrypted" cast).
            $table->text('tin')->nullable();
            $table->text('sss_no')->nullable();
            $table->text('philhealth_no')->nullable();
            $table->text('pagibig_no')->nullable();
            $table->text('bank_account_no')->nullable();
            $table->string('emergency_contact_name')->nullable();
            $table->string('emergency_contact_no', 30)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['last_name', 'first_name']);
        });

        Schema::create('employment_contracts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('position_id')->nullable()->constrained()->nullOnDelete();
            $table->string('employment_status', 20);
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->string('pay_basis', 10);          // monthly | daily | hourly
            $table->decimal('rate', 12, 2);           // pay per month / day / hour
            $table->string('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('leave_types', function (Blueprint $table) {
            $table->id();
            $table->string('code', 10)->unique();
            $table->string('name');
            $table->decimal('annual_credits', 5, 2)->nullable(); // null = unlimited
            $table->boolean('is_paid')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        // Per-employee override of a leave type's yearly credits (prorated, carried over, adjusted).
        Schema::create('leave_credits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('leave_type_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->decimal('credits', 5, 2);
            $table->string('remarks')->nullable();
            $table->timestamps();

            $table->unique(['employee_id', 'leave_type_id', 'year']);
        });

        Schema::create('leave_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained();
            $table->foreignId('leave_type_id')->constrained();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->boolean('half_day')->default(false);
            $table->decimal('days', 5, 2);
            $table->string('reason')->nullable();
            $table->string('status', 20)->default('pending')->index();
            $table->foreignId('filed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_remarks')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('attendance_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->date('work_date');
            $table->time('time_in')->nullable();
            $table->time('time_out')->nullable();
            $table->unsignedSmallInteger('minutes_late')->default(0);
            $table->unsignedSmallInteger('minutes_undertime')->default(0);
            $table->string('source', 20)->default('biometric'); // biometric | manual
            $table->string('remarks')->nullable();
            $table->timestamps();

            $table->unique(['employee_id', 'work_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_logs');
        Schema::dropIfExists('leave_requests');
        Schema::dropIfExists('leave_credits');
        Schema::dropIfExists('leave_types');
        Schema::dropIfExists('employment_contracts');
        Schema::dropIfExists('employees');
        Schema::dropIfExists('positions');
        Schema::dropIfExists('departments');
    }
};
