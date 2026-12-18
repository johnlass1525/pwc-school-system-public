<?php

use App\Modules\Accounting\Models\Fee;
use App\Modules\Registrar\Models\Program;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Subject fees of BSTM, BSTM - EP and BS Psych (Non-STEM/HUMMS) whose subject category was spelled differently from
 * the subject's in the 2020-2021 curricula, so they were never charged (user decision 2026-12-18). Each fee keeps its
 * name and amount; only the subject category changes to the subject's.
 */
return new class extends Migration
{
    /** @var array<int, array{0: string, 1: string, 2: string, 3: string}> [course code, fee name, old category, subject's category] */
    private const LINKS = [
        ['BSTM', 'Applied Business Tools & Technology', 'Applied Business Tools and Technologies', 'Applied Business Tools and Technologies in Tourism'],
        ['BSTM - EP', 'Applied Business Tools & Technology', 'Applied Business Tools and Technologies', 'Applied Business Tools and Technologies in Tourism'],
        ['BSTM', 'Philippine Gastronomical Tourism w/Tour', 'Philippine Gastronomical Tourism w/ Tour', 'Philippine Gastronomical Tourism'],
        ['BSTM - EP', 'Philippine Gastronomical Tourism w/Tour', 'Philippine Gastronomical Tourism w/ Tour', 'Philippine Gastronomical Tourism'],
        ['BSTM - EP', 'Micro Perspective of Tourism & Hospitality Management (w/ tour)', 'Micro Perspective of Tourism & Hospitality (with Tour)', 'Micro Perspective of Tourism & Hospitality'],
        ['BS PSYCH (NON- STEM/HUMMS)', 'ESPE - General Chemistry', 'General Biochemistry', 'General Chemistry'],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('fees')) {
            return;
        }
        foreach (self::LINKS as [$course, $name, $old, $new]) {
            $programId = Program::query()->where('code', $course)->value('id');
            if (! $programId) {
                continue;
            }
            Fee::query()->where('program_id', $programId)->where('name', $name)->where('subject_category', $old)->get()
                ->each(fn (Fee $fee) => $fee->update(['subject_category' => $new]));
        }
    }

    public function down(): void
    {
        foreach (self::LINKS as [$course, $name, $old, $new]) {
            $programId = Program::query()->where('code', $course)->value('id');
            Fee::query()->where('program_id', $programId)->where('name', $name)->where('subject_category', $new)->get()
                ->each(fn (Fee $fee) => $fee->update(['subject_category' => $old]));
        }
    }
};
