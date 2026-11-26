<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Versioned curricula for Senior High strands and College programs (e.g. "BSEd 2018, CMO 75 s. 2017").
 * Students are admitted under a curriculum and their enrollments load subjects from it.
 * Nursery to Grade 10 keep grade-level subject lists (curriculum_subjects without curriculum_id).
 */
return new class extends Migration
{
    private const PROGRAM_DEPARTMENTS = ['senior_high', 'college'];

    public function up(): void
    {
        Schema::create('curricula', function (Blueprint $table) {
            $table->id();
            $table->foreignId('program_id')->constrained();
            $table->string('code', 30)->unique();               // BSED-2018
            $table->string('name');                             // BSEd Curriculum 2018
            $table->string('effective_school_year', 20)->nullable(); // 2018-2019
            $table->string('reference')->nullable();            // CMO No. 75 s. 2017 / DepEd Order
            $table->string('notes')->nullable();
            $table->boolean('is_active')->default(true);        // offered to new students
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::table('curriculum_subjects', function (Blueprint $table) {
            $table->foreignId('curriculum_id')->nullable()->after('id')->constrained('curricula')->cascadeOnDelete();
            $table->index(['curriculum_id', 'grade_level_id', 'term_type']);
        });

        Schema::table('students', function (Blueprint $table) {
            $table->foreignId('program_id')->nullable()->after('lrn')->constrained();
            $table->foreignId('curriculum_id')->nullable()->after('program_id')->constrained('curricula');
        });

        Schema::table('enrollments', function (Blueprint $table) {
            $table->foreignId('curriculum_id')->nullable()->after('program_id')->constrained('curricula');
        });

        $this->convertExistingRows();

        // Program-specific rows now live inside curricula.
        // (MySQL: foreign keys need an index, so drop program_id's key and give grade_level_id
        // its own index before removing the old combined index.)
        Schema::table('curriculum_subjects', function (Blueprint $table) {
            $table->dropForeign(['program_id']);
            $table->index('grade_level_id');
        });
        Schema::table('curriculum_subjects', function (Blueprint $table) {
            $table->dropIndex(['grade_level_id', 'program_id', 'term_type']);
            $table->dropColumn('program_id');
        });
    }

    /**
     * Before: SHS/College subjects were rows keyed by grade level + program (or no program = core for all).
     * After: one "initial" curriculum per program holding its own rows plus the shared core rows.
     */
    private function convertExistingRows(): void
    {
        $programLevels = DB::table('grade_levels')->whereIn('department', self::PROGRAM_DEPARTMENTS)->pluck('department', 'id');
        if ($programLevels->isEmpty()) {
            return;
        }

        $rows = DB::table('curriculum_subjects')->whereIn('grade_level_id', $programLevels->keys())->get();

        foreach (DB::table('programs')->whereIn('department', self::PROGRAM_DEPARTMENTS)->get() as $program) {
            $own = $rows->filter(fn ($r) => (int) $r->program_id === (int) $program->id
                || ($r->program_id === null && $programLevels[$r->grade_level_id] === $program->department));

            if ($own->isEmpty()) {
                continue;
            }

            $curriculumId = DB::table('curricula')->insertGetId([
                'program_id' => $program->id,
                'code' => mb_substr(strtoupper($program->code).'-INITIAL', 0, 30),
                'name' => "{$program->code} curriculum",
                'notes' => 'Created from the subject lists that existed before curriculum versions.',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ($own as $r) {
                DB::table('curriculum_subjects')->insert([
                    'curriculum_id' => $curriculumId,
                    'grade_level_id' => $r->grade_level_id,
                    'program_id' => null,
                    'term_type' => $r->term_type,
                    'subject_id' => $r->subject_id,
                    'sort_order' => $r->sort_order,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            DB::table('enrollments')->where('program_id', $program->id)->update(['curriculum_id' => $curriculumId]);

            // Students take the program/curriculum of their latest enrollment in it.
            foreach (DB::table('enrollments')->where('program_id', $program->id)->orderBy('id')->get() as $e) {
                DB::table('students')->where('id', $e->student_id)->update(['program_id' => $program->id, 'curriculum_id' => $curriculumId]);
            }
        }

        DB::table('curriculum_subjects')->whereIn('id', $rows->pluck('id'))->delete();
    }

    public function down(): void
    {
        Schema::table('curriculum_subjects', function (Blueprint $table) {
            $table->foreignId('program_id')->nullable()->constrained()->cascadeOnDelete();
            $table->index(['grade_level_id', 'program_id', 'term_type']);
        });
        Schema::table('curriculum_subjects', fn (Blueprint $table) => $table->dropIndex(['grade_level_id']));
        Schema::table('enrollments', fn (Blueprint $table) => $table->dropConstrainedForeignId('curriculum_id'));
        Schema::table('students', function (Blueprint $table) {
            $table->dropConstrainedForeignId('curriculum_id');
            $table->dropConstrainedForeignId('program_id');
        });
        Schema::table('curriculum_subjects', function (Blueprint $table) {
            $table->dropIndex(['curriculum_id', 'grade_level_id', 'term_type']);
            $table->dropConstrainedForeignId('curriculum_id');
        });
        Schema::dropIfExists('curricula');
    }
};
