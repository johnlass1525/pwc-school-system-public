<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Class programs: when and where each section meets for each subject.
 * One row per meeting pattern (e.g. ITCC 001 Lec, BSIT 1-A, M-W-F 7:30-8:30 AM, Room 201).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rooms', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();      // 201, CL-1
            $table->string('name')->nullable();        // Computer Laboratory 1
            $table->string('building', 100)->nullable();
            $table->unsignedSmallInteger('capacity')->nullable();
            $table->string('type', 10)->default('lec'); // lec | lab
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('class_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('term_id')->constrained();                 // school year + semester
            $table->foreignId('section_id')->constrained();
            $table->foreignId('subject_id')->constrained();
            $table->foreignId('curriculum_id')->nullable()->constrained('curricula');
            $table->string('component', 5)->default('lec');              // lec | lab
            $table->unsignedTinyInteger('subject_term')->nullable();     // college 1st / 2nd Term
            $table->json('days');                                        // ["M","W","F"]
            $table->time('time_from');
            $table->time('time_to');
            $table->foreignId('room_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('instructor_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->string('offering_type', 20)->default('regular');     // regular | petition | tutorial | special
            $table->boolean('is_requested')->default(false);             // subject outside the curriculum year/semester
            $table->timestamps();
            $table->softDeletes();

            $table->index(['term_id', 'section_id']);
            $table->index(['term_id', 'room_id']);
            $table->index(['term_id', 'instructor_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('class_schedules');
        Schema::dropIfExists('rooms');
    }
};
