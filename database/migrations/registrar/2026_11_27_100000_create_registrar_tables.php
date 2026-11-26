<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_years', function (Blueprint $table) {
            $table->id();
            $table->string('name', 20)->unique(); // 2026-2027
            $table->date('starts_on');
            $table->date('ends_on');
            $table->boolean('is_current')->default(false);
            $table->timestamps();
        });

        // Full year (Nursery-Grade 10), or semesters/summer (Senior High, College).
        Schema::create('terms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_year_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->boolean('enrollment_open')->default(false);
            $table->timestamps();

            $table->unique(['school_year_id', 'type']);
        });

        // Nursery, Kinder, Grade 1-12, College 1st-4th year.
        Schema::create('grade_levels', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name', 50);
            $table->string('department', 20)->index();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        // Senior High strands (STEM, ABM, ...) and college degree programs (BSEd, BSBA, ...).
        Schema::create('programs', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name');
            $table->string('department', 20)->index();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('subjects', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name');
            $table->string('department', 20)->index();
            $table->decimal('units', 4, 1)->default(0); // college units; 0 for basic ed
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        // Which subjects a grade level (and program) takes in a given term type.
        Schema::create('curriculum_subjects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('grade_level_id')->constrained()->cascadeOnDelete();
            $table->foreignId('program_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('term_type', 20);
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['grade_level_id', 'program_id', 'term_type']);
        });

        Schema::create('sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_year_id')->constrained()->cascadeOnDelete();
            $table->foreignId('grade_level_id')->constrained();
            $table->foreignId('program_id')->nullable()->constrained();
            $table->string('name', 50);
            $table->string('adviser_name')->nullable(); // linked to HR employees later
            $table->unsignedSmallInteger('capacity')->default(40);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['school_year_id', 'grade_level_id', 'name']);
        });

        Schema::create('enrollments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained();
            $table->foreignId('term_id')->constrained();
            $table->foreignId('grade_level_id')->constrained();
            $table->foreignId('program_id')->nullable()->constrained();
            $table->foreignId('section_id')->nullable()->constrained();
            $table->string('status', 20)->default('enrolled')->index();
            $table->timestamp('enrolled_at')->nullable();
            $table->string('remarks')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['student_id', 'term_id']);
        });

        Schema::create('enrollment_subjects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('enrollment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained();
            $table->decimal('final_grade', 5, 2)->nullable();
            $table->string('remark', 20)->nullable();
            $table->timestamps();

            $table->unique(['enrollment_id', 'subject_id']);
        });

        Schema::create('grades', function (Blueprint $table) {
            $table->id();
            $table->foreignId('enrollment_subject_id')->constrained()->cascadeOnDelete();
            $table->string('period', 20); // q1..q4, prelim, midterm, final
            $table->decimal('grade', 5, 2);
            $table->foreignId('encoded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('change_reason')->nullable(); // required when an existing grade is changed
            $table->timestamps();

            $table->unique(['enrollment_subject_id', 'period']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('grades');
        Schema::dropIfExists('enrollment_subjects');
        Schema::dropIfExists('enrollments');
        Schema::dropIfExists('sections');
        Schema::dropIfExists('curriculum_subjects');
        Schema::dropIfExists('subjects');
        Schema::dropIfExists('programs');
        Schema::dropIfExists('grade_levels');
        Schema::dropIfExists('terms');
        Schema::dropIfExists('school_years');
    }
};
