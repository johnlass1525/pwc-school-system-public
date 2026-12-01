<?php

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Models\Fee;
use App\Modules\Accounting\Models\FeeExcludedSubject;
use App\Modules\Accounting\Models\PaymentScheme;
use App\Modules\Registrar\Models\SchoolYear;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Update / edit fees: copy a school year's fee table to another year, with an optional increase. */
class FeeMaintenanceService
{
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
                    'grade_level_id' => $fee->grade_level_id, 'subject_id' => $fee->subject_id,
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
                        'due_on' => ! empty($step['due_on']) ? \Illuminate\Support\Carbon::parse($step['due_on'])->addDays((int) $shift)->toDateString() : null,
                    ])->all(),
                ]);
                $copied['schemes']++;
            }

            return $copied;
        });
    }
}
