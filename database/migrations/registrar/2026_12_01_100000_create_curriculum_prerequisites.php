<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // "EDUC 102 requires EDUC 101" within one curriculum.
        Schema::create('curriculum_subject_prerequisites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('curriculum_subject_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained(); // the prerequisite subject
            $table->timestamps();

            $table->unique(['curriculum_subject_id', 'subject_id'], 'curriculum_prereq_unique');
        });

        // Why a subject was loaded although a prerequisite wasn't passed (transferee credit, petition, ...).
        Schema::table('enrollment_subjects', function (Blueprint $table) {
            $table->string('prerequisite_override')->nullable()->after('remark');
        });
    }

    public function down(): void
    {
        Schema::table('enrollment_subjects', fn (Blueprint $table) => $table->dropColumn('prerequisite_override'));
        Schema::dropIfExists('curriculum_subject_prerequisites');
    }
};
