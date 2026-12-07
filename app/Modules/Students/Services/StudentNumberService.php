<?php

namespace App\Modules\Students\Services;

use App\Modules\Registrar\Models\SchoolYear;
use App\Modules\Students\Models\Student;
use Closure;
use RuntimeException;

/**
 * Issues student numbers in the format YY-NNNN-NNN, e.g. 26-3464-372:
 *   YY   = the school year the student is registered in (SY 2026-2027 → 26),
 *   NNNN = 4 random digits, NNN = 3 random digits.
 * Numbers are checked against existing students (including archived ones) so they never repeat;
 * the unique index on students.student_no is the final guard.
 */
class StudentNumberService
{
    private ?Closure $random = null;

    /** @param  int|null  $year  school-year start year; defaults to the current school year */
    public function next(?int $year = null): string
    {
        $prefix = sprintf('%02d', ($year ?? $this->currentSchoolYearStart()) % 100);

        for ($attempt = 0; $attempt < 50; $attempt++) {
            $number = sprintf('%s-%s', $prefix, $this->randomDigits());

            if (! Student::withTrashed()->where('student_no', $number)->orWhere('portal_username', $number)->exists()) {
                return $number;
            }
        }

        throw new RuntimeException("Could not find a free student number for {$prefix}- after 50 tries.");
    }

    /** Start year of the current school year (e.g. 2026 for 2026-2027), or this calendar year if none is set. */
    public function currentSchoolYearStart(): int
    {
        return (int) (SchoolYear::current()?->starts_on?->format('Y') ?? now()->format('Y'));
    }

    /** "3464-372" */
    private function randomDigits(): string
    {
        if ($this->random) {
            return ($this->random)();
        }

        return sprintf('%04d-%03d', random_int(0, 9999), random_int(0, 999));
    }

    /** For tests: supply the "random" part (e.g. to force a collision). */
    public function useRandom(Closure $random): static
    {
        $this->random = $random;

        return $this;
    }
}
