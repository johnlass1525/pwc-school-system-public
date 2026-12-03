<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Re-assign units enrolled (Change of subjects): a student may take only the lecture or only the laboratory part of a
 * subject (null = both). The units counted for the load and tuition follow (user decision 2026-12-03).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('enrollment_subjects', function (Blueprint $table) {
            $table->string('part', 3)->nullable()->after('term');
        });
    }

    public function down(): void
    {
        Schema::table('enrollment_subjects', function (Blueprint $table) {
            $table->dropColumn('part');
        });
    }
};
