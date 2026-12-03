<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The current (default) semester, set together with the current school year on School years. Every school year /
 * semester dropdown starts on it; Pre-Nursery to Grade 10 and Senior High start on that school year's Full year.
 * The current school year's first semester open for enrollment becomes current.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('terms', function (Blueprint $table) {
            $table->boolean('is_current')->default(false)->after('enrollment_open');
        });

        $yearId = DB::table('school_years')->where('is_current', true)->value('id');
        $termId = $yearId ? DB::table('terms')->where('school_year_id', $yearId)->where('type', '!=', 'full_year')
            ->orderByDesc('enrollment_open')->orderByRaw("case type when 'first_semester' then 1 when 'second_semester' then 2 else 3 end")
            ->value('id') : null;
        if ($termId) {
            DB::table('terms')->where('id', $termId)->update(['is_current' => true]);
        }
    }

    public function down(): void
    {
        Schema::table('terms', function (Blueprint $table) {
            $table->dropColumn('is_current');
        });
    }
};
