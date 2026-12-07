<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * College sections are Regular (day) or Evening classes, like their curricula. Existing sections of an Evening
 * course (e.g. BSIT - EP) become Evening sections; every other section stays Regular.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sections', function (Blueprint $table) {
            $table->string('class_schedule', 20)->default('regular')->after('program_id');
        });

        DB::table('sections')
            ->whereIn('program_id', DB::table('programs')->where('class_schedule', 'evening')->select('id'))
            ->update(['class_schedule' => 'evening']);
    }

    public function down(): void
    {
        Schema::table('sections', function (Blueprint $table) {
            $table->dropColumn('class_schedule');
        });
    }
};
