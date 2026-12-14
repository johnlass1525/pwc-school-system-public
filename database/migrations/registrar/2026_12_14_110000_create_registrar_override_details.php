<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('minimum_subject_capacities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('term_id')->constrained()->cascadeOnDelete();
            $table->foreignId('section_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('minimum_students');
            $table->timestamps();
            $table->unique(['term_id', 'section_id', 'subject_id'], 'minimum_capacity_offering_unique');
        });

        Schema::table('enrollment_subjects', function (Blueprint $table): void {
            $table->string('repeat_reason')->nullable();
            $table->foreignId('repeat_marked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('repeat_marked_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('enrollment_subjects', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('repeat_marked_by');
            $table->dropColumn(['repeat_reason', 'repeat_marked_at']);
        });

        Schema::dropIfExists('minimum_subject_capacities');
    }
};
