<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Senior High offers two strands from 2026-2027: Academics and Tech Pro (decided by the school, 2026-12-01).
 * STEM and ABM are set inactive: hidden from new students and enrollments; existing records keep them.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        foreach ([['ACADEMICS', 'Academics'], ['TECH PRO', 'Tech Pro']] as [$code, $name]) {
            if (! DB::table('programs')->where('code', $code)->exists()) {
                DB::table('programs')->insert(['code' => $code, 'name' => $name, 'department' => 'senior_high', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
            }
        }

        DB::table('programs')->where('department', 'senior_high')->whereIn('code', ['STEM', 'ABM', 'HUMSS'])->update(['is_active' => false, 'updated_at' => $now]);
    }

    public function down(): void
    {
        DB::table('programs')->where('department', 'senior_high')->whereIn('code', ['STEM', 'ABM', 'HUMSS'])->update(['is_active' => true]);
        DB::table('programs')->whereIn('code', ['ACADEMICS', 'TECH PRO'])->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('curricula')->whereColumn('curricula.program_id', 'programs.id'))->delete();
    }
};
