<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Temporary IDs: a student registered on Admission > Registration gets a temporary ID (a running number of up to 8
 * digits) and is_temporary; the official YY-NNNN-NNN student number is issued when the student is first enrolled,
 * and the temporary ID is kept in temporary_no. Students already in the system keep their numbers (user request
 * 2026-12-18).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->boolean('is_temporary')->default(false)->after('student_no')->index();
            $table->string('temporary_no', 20)->nullable()->after('is_temporary')->index();
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->dropIndex(['is_temporary']);
            $table->dropIndex(['temporary_no']);
            $table->dropColumn(['is_temporary', 'temporary_no']);
        });
    }
};
