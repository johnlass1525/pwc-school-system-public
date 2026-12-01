<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A student's school record (as opposed to personal data): how and when they entered,
 * their current year level standing and regularity. Changes go through
 * Admission > Change critical info., which logs each one with a reason.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->string('entry_status', 20)->default('new')->after('status');
            $table->string('regularity', 15)->default('regular')->after('entry_status');
            $table->foreignId('grade_level_id')->nullable()->after('curriculum_id')->constrained('grade_levels')->nullOnDelete();
            $table->date('admitted_on')->nullable()->after('regularity');
            $table->foreignId('entry_term_id')->nullable()->after('admitted_on')->constrained('terms')->nullOnDelete();
            $table->string('last_school')->nullable()->after('entry_term_id');
            $table->string('last_school_year', 20)->nullable()->after('last_school');
            $table->string('previous_course')->nullable()->after('last_school_year');
            $table->string('entry_remarks')->nullable()->after('previous_course');
        });

        Schema::create('student_record_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->string('operation', 40);
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('reason');
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['student_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_record_changes');

        Schema::table('students', function (Blueprint $table) {
            $table->dropForeign(['grade_level_id']);
            $table->dropForeign(['entry_term_id']);
            $table->dropColumn(['entry_status', 'regularity', 'grade_level_id', 'admitted_on', 'entry_term_id',
                'last_school', 'last_school_year', 'previous_course', 'entry_remarks']);
        });
    }
};
