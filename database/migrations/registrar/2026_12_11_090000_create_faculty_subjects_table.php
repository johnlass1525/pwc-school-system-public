<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Subjects a faculty member can teach (Registrar > Subjects faculty can teach), and their maximum
 * teaching load in units. Class schedules only accept an instructor who can teach the subject and
 * still has room in their load.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('faculty_subjects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['employee_id', 'subject_id']);
        });

        Schema::table('employees', function (Blueprint $table) {
            $table->decimal('max_load_units', 4, 1)->nullable()->after('biometric_id');
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn('max_load_units');
        });

        Schema::dropIfExists('faculty_subjects');
    }
};
