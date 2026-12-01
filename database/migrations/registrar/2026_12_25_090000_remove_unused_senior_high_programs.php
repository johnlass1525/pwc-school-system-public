<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Database\Migrations\Migration;

/**
 * Senior High has only two strands, Academics and Tech Pro, private or public (decided by the school, 2026-12-01).
 * Other Senior High programs that nothing uses (no curriculum with students, enrollment, section or fee) are
 * removed (soft-deleted, so they can be restored). Programs still in use (e.g. STEM) are left inactive.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        $unused = DB::table('programs')
            ->where('department', 'senior_high')->whereNull('deleted_at')
            ->whereNotIn('code', ['ACADEMICS', 'TECH PRO'])
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('students')->whereColumn('students.program_id', 'programs.id'))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('enrollments')->whereColumn('enrollments.program_id', 'programs.id'))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('sections')->whereColumn('sections.program_id', 'programs.id'))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('fees')->whereColumn('fees.program_id', 'programs.id'))
            ->pluck('id');

        DB::table('programs')->whereIn('id', $unused)->update(['is_active' => false, 'deleted_at' => $now, 'updated_at' => $now]);
    }

    public function down(): void
    {
        // Restore from Programs & strands → Trashed filter if needed.
    }
};
