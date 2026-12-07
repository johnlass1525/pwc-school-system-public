<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('faculty_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('class_schedule_id')->constrained();
            $table->foreignId('enrollment_subject_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('student_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->constrained('users');
            $table->string('kind', 32);
            $table->string('title', 160);
            $table->date('recorded_on');
            $table->date('ends_on')->nullable();
            $table->text('details');
            $table->timestamps();
            $table->softDeletes();
            $table->index(['class_schedule_id', 'kind', 'enrollment_subject_id'], 'faculty_records_by_class');
        });

        Schema::create('faculty_attendance', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('class_schedule_id')->constrained();
            $table->foreignId('enrollment_subject_id')->constrained()->cascadeOnDelete();
            $table->foreignId('recorded_by')->constrained('users');
            $table->date('attendance_date');
            $table->string('status', 16);
            $table->timestamps();
            $table->unique(['class_schedule_id', 'attendance_date', 'enrollment_subject_id'], 'faculty_attendance_by_class');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('faculty_attendance');
        Schema::dropIfExists('faculty_records');
    }
};
