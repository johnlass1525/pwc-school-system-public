<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Curriculum rules beyond prerequisites:
 * - year standing: a subject only for students at a year level or higher ("3rd year standing");
 * - co-requisites: subjects taken in the same term (or already passed);
 * - subject equivalents: a passed subject counts as passing its equivalent (shiftees, curriculum changes).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('curriculum_subjects', function (Blueprint $table) {
            $table->foreignId('standing_grade_level_id')->nullable()->after('term')
                ->constrained('grade_levels')->nullOnDelete();
        });

        Schema::create('curriculum_subject_corequisites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('curriculum_subject_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained();
            $table->timestamps();

            $table->unique(['curriculum_subject_id', 'subject_id'], 'curriculum_coreq_unique');
        });

        // One row per direction, so "A equals B" is also "B equals A".
        Schema::create('subject_equivalents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->foreignId('equivalent_subject_id')->constrained('subjects')->cascadeOnDelete();
            $table->string('notes')->nullable();
            $table->timestamps();

            $table->unique(['subject_id', 'equivalent_subject_id'], 'subject_equivalent_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subject_equivalents');
        Schema::dropIfExists('curriculum_subject_corequisites');
        Schema::table('curriculum_subjects', function (Blueprint $table) {
            $table->dropConstrainedForeignId('standing_grade_level_id');
        });
    }
};
