<?php

namespace App\Modules\Students\Services;

use App\Modules\Students\Models\StudentNumberSequence;
use Illuminate\Support\Facades\DB;

/**
 * Issues student numbers in the format YYYY-NNNNN (e.g. 2026-00001),
 * restarting at 00001 each calendar year.
 */
class StudentNumberService
{
    public function next(?int $year = null): string
    {
        $year ??= (int) now()->format('Y');

        return DB::transaction(function () use ($year) {
            StudentNumberSequence::query()->firstOrCreate(['year' => $year]);

            // Row lock so two registrars saving at once never get the same number.
            $sequence = StudentNumberSequence::query()
                ->where('year', $year)
                ->lockForUpdate()
                ->firstOrFail();

            $sequence->increment('last_number');

            return sprintf('%d-%05d', $year, $sequence->last_number);
        });
    }
}
