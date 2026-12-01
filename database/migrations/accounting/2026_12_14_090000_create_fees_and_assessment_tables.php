<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fees & Assessment: fee table, excluded subjects, payment schemes, assessments of enrollments,
 * fee adjustments, and payments (official receipts). Money is decimal(12,2).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_year_id')->constrained()->cascadeOnDelete();
            $table->string('category', 30);
            $table->string('name');
            $table->string('basis', 20);
            $table->decimal('amount', 12, 2);
            $table->string('department', 30)->nullable();
            $table->foreignId('program_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('grade_level_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('subject_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('counts_as_tuition')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['school_year_id', 'category']);
        });

        Schema::create('fee_excluded_subjects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_year_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->string('reason')->nullable();
            $table->timestamps();

            $table->unique(['school_year_id', 'subject_id']);
        });

        Schema::create('payment_schemes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_year_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->decimal('tuition_discount_percent', 5, 2)->default(0);
            $table->json('installments');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['school_year_id', 'name']);
        });

        Schema::create('assessments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('enrollment_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('payment_scheme_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('tuition_units', 5, 1)->default(0);
            $table->decimal('gross', 12, 2)->default(0);
            $table->decimal('tuition_total', 12, 2)->default(0);
            $table->decimal('discount', 12, 2)->default(0);
            $table->decimal('net', 12, 2)->default(0);
            $table->foreignId('assessed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('assessed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('assessment_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assessment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('fee_id')->nullable()->constrained()->nullOnDelete();
            $table->string('category', 30);
            $table->string('description');
            $table->decimal('quantity', 6, 1)->default(1);
            $table->decimal('rate', 12, 2)->default(0);
            $table->decimal('amount', 12, 2);
            $table->boolean('counts_as_tuition')->default(false);
            $table->timestamps();
        });

        Schema::create('assessment_installments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assessment_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('sequence');
            $table->string('label', 60);
            $table->date('due_on')->nullable();
            $table->decimal('amount', 12, 2);
            $table->timestamps();
        });

        Schema::create('fee_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('enrollment_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            $table->string('description');
            $table->decimal('amount', 12, 2);
            $table->string('reason')->nullable();
            $table->date('adjusted_on');
            $table->foreignId('adjusted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->string('or_no', 30)->unique();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->date('paid_on');
            $table->string('method', 20);
            $table->string('check_no', 50)->nullable();
            $table->string('bank', 100)->nullable();
            $table->date('check_date')->nullable();
            $table->string('reference_no', 100)->nullable();
            $table->string('payer')->nullable();
            $table->decimal('total', 12, 2);
            $table->string('remarks')->nullable();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20)->default('valid');
            $table->string('cancel_reason')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->index(['paid_on', 'status']);
        });

        Schema::create('payment_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('enrollment_id')->nullable()->constrained()->nullOnDelete();
            $table->string('description');
            $table->decimal('amount', 12, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_lines');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('fee_adjustments');
        Schema::dropIfExists('assessment_installments');
        Schema::dropIfExists('assessment_lines');
        Schema::dropIfExists('assessments');
        Schema::dropIfExists('payment_schemes');
        Schema::dropIfExists('fee_excluded_subjects');
        Schema::dropIfExists('fees');
    }
};
