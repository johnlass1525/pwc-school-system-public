<?php

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Models\Fee;
use App\Modules\Accounting\Models\FeeExcludedSubject;
use App\Modules\Accounting\Models\PaymentScheme;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\SchoolYear;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Update / edit fees: copy a school year's fee table to another year, or one course's list to another course. */
class FeeMaintenanceService
{
    /**
     * Copy the fees of one course (null = the "All courses" default list) to another course in the same
     * school year, for the chosen categories. Fees the target already has (same category, name, subject,
     * year level and semester) are skipped.
     *
     * @param  array<int, string>  $categories  FeeCategory values
     * @return int number of fees copied
     */
    public function copyCourse(SchoolYear $year, ?int $fromProgramId, int $toProgramId, array $categories, float $increasePercent = 0): int
    {
        if ($fromProgramId === $toProgramId) {
            throw ValidationException::withMessages(['to_program_id' => 'Choose a different course to copy to.']);
        }

        $department = Program::query()->findOrFail($toProgramId)->department;

        return DB::transaction(function () use ($year, $fromProgramId, $toProgramId, $categories, $increasePercent, $department) {
            $copied = 0;
            $source = Fee::query()->where('school_year_id', $year->id)
                ->whereIn('category', $categories)
                ->when($fromProgramId, fn ($q) => $q->where('program_id', $fromProgramId), fn ($q) => $q->whereNull('program_id')
                    ->where(fn ($q) => $q->whereNull('department')->orWhere('department', $department?->value)))
                ->get();

            foreach ($source as $fee) {
                $exists = Fee::query()->where([
                    'school_year_id' => $year->id, 'category' => $fee->category, 'name' => $fee->name, 'program_id' => $toProgramId,
                    'subject_id' => $fee->subject_id, 'subject_category' => $fee->subject_category, 'grade_level_id' => $fee->grade_level_id, 'term_type' => $fee->term_type?->value,
                ])->exists();
                if ($exists) {
                    continue;
                }

                Fee::query()->create([
                    ...$fee->only($fee->getFillable()),
                    'program_id' => $toProgramId,
                    'department' => $department,
                    'amount' => round((float) $fee->amount * (1 + $increasePercent / 100), 2),
                ]);
                $copied++;
            }

            return $copied;
        });
    }

    /** @return array{fees: int, excluded: int, schemes: int} number of rows copied (existing ones are skipped) */
    public function copy(SchoolYear $from, SchoolYear $to, float $increasePercent = 0): array
    {
        if ($from->is($to)) {
            throw ValidationException::withMessages(['to_school_year_id' => 'Choose a different school year to copy to.']);
        }

        return DB::transaction(function () use ($from, $to, $increasePercent) {
            $copied = ['fees' => 0, 'excluded' => 0, 'schemes' => 0];

            foreach (Fee::query()->where('school_year_id', $from->id)->get() as $fee) {
                $exists = Fee::query()->where([
                    'school_year_id' => $to->id, 'category' => $fee->category, 'name' => $fee->name,
                    'department' => $fee->department?->value, 'program_id' => $fee->program_id,
                    'grade_level_id' => $fee->grade_level_id, 'subject_id' => $fee->subject_id, 'subject_category' => $fee->subject_category, 'term_type' => $fee->term_type?->value,
                ])->exists();
                if ($exists) {
                    continue;
                }

                Fee::query()->create([
                    ...$fee->only($fee->getFillable()),
                    'school_year_id' => $to->id,
                    'amount' => round((float) $fee->amount * (1 + $increasePercent / 100), 2),
                ]);
                $copied['fees']++;
            }

            foreach (FeeExcludedSubject::query()->where('school_year_id', $from->id)->get() as $row) {
                $created = FeeExcludedSubject::query()->firstOrCreate(
                    ['school_year_id' => $to->id, 'subject_id' => $row->subject_id],
                    ['reason' => $row->reason],
                );
                $copied['excluded'] += $created->wasRecentlyCreated ? 1 : 0;
            }

            // Installment due dates move by the gap between the two school years' start dates.
            $shift = $from->starts_on && $to->starts_on ? $from->starts_on->diffInDays($to->starts_on, false) : 0;
            foreach (PaymentScheme::query()->where('school_year_id', $from->id)->get() as $scheme) {
                if (PaymentScheme::query()->where(['school_year_id' => $to->id, 'name' => $scheme->name])->exists()) {
                    continue;
                }
                PaymentScheme::query()->create([
                    ...$scheme->only($scheme->getFillable()),
                    'school_year_id' => $to->id,
                    'installments' => collect($scheme->installments)->map(fn ($step) => [
                        ...$step,
                        'due_on' => ! empty($step['due_on']) ? Carbon::parse($step['due_on'])->addDays((int) $shift)->toDateString() : null,
                    ])->all(),
                ]);
                $copied['schemes']++;
            }

            return $copied;
        });
    }
}
