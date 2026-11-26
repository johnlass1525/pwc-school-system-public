<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * - curricula.class_schedule: Regular or Evening set of a course (existing curricula are Regular).
 * - curriculum_subject_options: subjects a student may take in place of an elective slot
 *   (e.g. "GE Elective 1" → Gender and Society, Environmental Science, ...).
 * - 5th Year College grade level for evening classes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('curricula', function (Blueprint $table) {
            $table->string('class_schedule', 10)->default('regular')->after('major');
        });

        Schema::create('curriculum_subject_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('curriculum_subject_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained(); // the subject that may be taken instead
            $table->timestamps();

            $table->unique(['curriculum_subject_id', 'subject_id'], 'curriculum_option_unique');
        });

        if (DB::table('grade_levels')->where('code', 'COL4')->exists() && DB::table('grade_levels')->where('code', 'COL5')->doesntExist()) {
            DB::table('grade_levels')->insert([
                'code' => 'COL5',
                'name' => '5th Year College',
                'department' => 'college',
                'sort_order' => (int) DB::table('grade_levels')->where('code', 'COL4')->value('sort_order') + 10,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('curriculum_subject_options');
        Schema::table('curricula', fn (Blueprint $table) => $table->dropColumn('class_schedule'));
    }
};
