<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Curriculum versions for Pre-Nursery to Grade 10 (user decision 2026-12-04): a curriculum belongs to a department
 * (Preschool, Elementary, Junior High, Senior High, College). Senior High and College curricula still belong to a
 * strand or course; Preschool, Elementary and Junior High curricula have no course. Existing curricula take their
 * course's department.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('curricula', function (Blueprint $table) {
            $table->string('department', 20)->nullable()->after('id');
            $table->foreignId('program_id')->nullable()->change();
        });

        DB::table('curricula')->update([
            'department' => DB::raw('(select programs.department from programs where programs.id = curricula.program_id)'),
        ]);
    }

    public function down(): void
    {
        DB::table('curricula')->whereNull('program_id')->delete();

        Schema::table('curricula', function (Blueprint $table) {
            $table->foreignId('program_id')->nullable(false)->change();
            $table->dropColumn('department');
        });
    }
};
