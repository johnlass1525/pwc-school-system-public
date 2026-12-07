<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('faculty_evaluations', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->foreignId('term_id')->constrained()->restrictOnDelete();
            $table->foreignId('section_id')->constrained()->restrictOnDelete();
            $table->foreignId('subject_id')->constrained()->restrictOnDelete();
            $table->foreignId('instructor_id')->constrained('employees')->restrictOnDelete();
            $table->unsignedTinyInteger('subject_term')->nullable();
            $table->unsignedSmallInteger('questionnaire_version');
            $table->date('opens_on');
            $table->date('closes_on');
            $table->boolean('is_published')->default(false);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['is_published', 'opens_on', 'closes_on'], 'faculty_evaluations_availability');
        });

        Schema::create('faculty_evaluation_responses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('faculty_evaluation_id')->constrained()->restrictOnDelete();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->json('answers');
            $table->timestamps();

            $table->unique(['faculty_evaluation_id', 'student_id'], 'one_faculty_response_per_student');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('faculty_evaluation_responses');
        Schema::dropIfExists('faculty_evaluations');
    }
};
