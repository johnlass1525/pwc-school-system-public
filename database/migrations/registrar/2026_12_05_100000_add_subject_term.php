<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * College semesters have a 1st Term and a 2nd Term; each subject runs in one of them
 * (null = whole semester / not split).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('curriculum_subjects', function (Blueprint $table) {
            $table->unsignedTinyInteger('term')->nullable()->after('term_type');
        });

        Schema::table('enrollment_subjects', function (Blueprint $table) {
            $table->unsignedTinyInteger('term')->nullable()->after('subject_id');
        });
    }

    public function down(): void
    {
        Schema::table('enrollment_subjects', fn (Blueprint $table) => $table->dropColumn('term'));
        Schema::table('curriculum_subjects', fn (Blueprint $table) => $table->dropColumn('term'));
    }
};
