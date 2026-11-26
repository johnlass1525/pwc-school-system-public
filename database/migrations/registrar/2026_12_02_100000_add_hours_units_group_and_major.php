<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Subjects: lecture/lab hours and units, and a subject group (as on the CHED prospectus).
 * `units` stays as the total (lec + lab) so grades, GWA and transcripts keep working.
 * Curricula: an optional major (e.g. BSEd major in English).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subjects', function (Blueprint $table) {
            $table->decimal('lec_hours', 5, 1)->default(0)->after('units');
            $table->decimal('lab_hours', 5, 1)->default(0)->after('lec_hours');
            $table->decimal('lec_units', 4, 1)->default(0)->after('lab_hours');
            $table->decimal('lab_units', 4, 1)->default(0)->after('lec_units');
            $table->string('subject_group', 100)->nullable()->after('lab_units');
        });

        // Existing subjects: treat their units as lecture units.
        $perUnit = (float) config('curriculum.hours_per_lec_unit', 18);
        DB::table('subjects')->where('units', '>', 0)->update([
            'lec_units' => DB::raw('units'),
            'lec_hours' => DB::raw("units * {$perUnit}"),
        ]);

        Schema::table('curricula', function (Blueprint $table) {
            $table->string('major', 100)->nullable()->after('program_id');
        });
    }

    public function down(): void
    {
        Schema::table('curricula', fn (Blueprint $table) => $table->dropColumn('major'));
        Schema::table('subjects', fn (Blueprint $table) => $table->dropColumn(['lec_hours', 'lab_hours', 'lec_units', 'lab_units', 'subject_group']));
    }
};
