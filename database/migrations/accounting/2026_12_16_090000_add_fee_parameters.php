<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fee parameters (as in the old Other Charges Maintenance page) and per-course fee lists.
 *
 * Data: a course that has its own fees in a category no longer gets the "all courses" fees of that
 * category, so for every course that already had some fees of its own, the general fees of the same
 * category are copied into the course's list (amounts unchanged, so assessments stay the same).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fees', function (Blueprint $table) {
            $table->string('term_type', 20)->nullable()->after('grade_level_id');
            $table->string('charge_to', 20)->nullable()->after('subject_id');
            $table->boolean('foreign_only')->default(false)->after('charge_to');
            $table->boolean('yearly')->default(false)->after('foreign_only');
            $table->boolean('charged_once')->default(false)->after('yearly');
            $table->boolean('is_optional')->default(false)->after('charged_once');
            $table->string('remarks')->nullable()->after('is_active');
        });

        Schema::table('assessments', function (Blueprint $table) {
            $table->json('optional_fee_ids')->nullable()->after('payment_scheme_id');
        });

        $now = now();
        $own = DB::table('fees')->whereNull('deleted_at')->whereNotNull('program_id')
            ->select('school_year_id', 'category', 'program_id')->distinct()->get();

        foreach ($own as $course) {
            $department = DB::table('programs')->where('id', $course->program_id)->value('department');
            $general = DB::table('fees')->whereNull('deleted_at')->whereNull('program_id')
                ->where('school_year_id', $course->school_year_id)->where('category', $course->category)
                ->where(fn ($q) => $q->whereNull('department')->orWhere('department', $department))
                ->get();

            foreach ($general as $fee) {
                $exists = DB::table('fees')->whereNull('deleted_at')
                    ->where('school_year_id', $fee->school_year_id)->where('category', $fee->category)
                    ->where('program_id', $course->program_id)->where('name', $fee->name)
                    ->where('subject_id', $fee->subject_id)->where('grade_level_id', $fee->grade_level_id)
                    ->exists();
                if ($exists) {
                    continue;
                }

                $row = (array) $fee;
                unset($row['id']);
                DB::table('fees')->insert([...$row, 'program_id' => $course->program_id, 'department' => $department, 'created_at' => $now, 'updated_at' => $now]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('assessments', function (Blueprint $table) {
            $table->dropColumn('optional_fee_ids');
        });
        Schema::table('fees', function (Blueprint $table) {
            $table->dropColumn(['term_type', 'charge_to', 'foreign_only', 'yearly', 'charged_once', 'is_optional', 'remarks']);
        });
    }
};
