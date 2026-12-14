<?php

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Enums\FeeBasis;
use App\Modules\Accounting\Enums\FeeCategory;
use App\Modules\Accounting\Models\Fee;
use App\Modules\Registrar\Enums\ClassSchedule;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Models\GradeLevel;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\SchoolYear;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * College tuition list, as the old system's "List of tuition fee for <school year>": one row per course (and major),
 * with its fee type (per unit / total tuition), one rate for all years or a rate per year level (evening programs:
 * 550 / 500 / 450 / 400 / 350). A course's tuition = its own Tuition fees (no semester / charge-to parameter);
 * courses without any use the College "All courses" tuition.
 */
class TuitionListService
{
    /** Year level columns of the list (1st to 6th year). */
    public const YEARS = [1, 2, 3, 4, 5, 6];

    /** @return array<int, int> year number => College grade level id ("COL1" = 1st year), for the levels that exist */
    public function levels(): array
    {
        return GradeLevel::query()->where('department', Department::College)->pluck('id', 'code')
            ->filter(fn ($id, $code) => preg_match('/^COL([1-6])$/', $code))
            ->mapWithKeys(fn ($id, $code) => [(int) substr($code, 3) => $id])->sortKeys()->all();
    }

    /** Tuition fees of one course (program) or of the "All courses" College list (null), as the list counts them. */
    private function tuitionQuery(SchoolYear $year, ?int $programId): Builder
    {
        return Fee::query()->where('school_year_id', $year->id)->where('category', FeeCategory::Tuition)
            ->where('name', 'Tuition')->whereNull('term_type')->whereNull('charge_to')->whereNull('subject_id')
            ->when($programId, fn ($q) => $q->where('program_id', $programId),
                fn ($q) => $q->whereNull('program_id')->whereNull('grade_level_id')->where('department', Department::College));
    }

    /**
     * Rows of the list: College courses ordered by code, then major; evening = Evening class schedule.
     *
     * @return Collection<int, array{program: Program, label: string, evening: bool, basis: FeeBasis, all: ?float, years: array<int, float>, default: bool}>
     */
    public function rows(SchoolYear $year, ?string $schedule = null, ?string $search = null): Collection
    {
        $levels = array_flip($this->levels());
        $default = $this->tuitionQuery($year, null)->where('is_active', true)->first();
        $fees = Fee::query()->where('school_year_id', $year->id)->where('category', FeeCategory::Tuition)->where('name', 'Tuition')
            ->whereNull('term_type')->whereNull('charge_to')->whereNull('subject_id')->where('is_active', true)
            ->whereNotNull('program_id')->get()->groupBy('program_id');

        return Program::query()->where('department', Department::College)
            ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $fees->keys()))
            ->when($schedule === ClassSchedule::Evening->value, fn ($q) => $q->where('class_schedule', ClassSchedule::Evening))
            ->when($schedule === ClassSchedule::Regular->value, fn ($q) => $q->where(fn ($q) => $q->where('class_schedule', '!=', ClassSchedule::Evening)->orWhereNull('class_schedule')))
            ->when(filled($search), fn ($q) => $q->where(fn ($q) => $q->where('code', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%")->orWhere('major', 'like', "%{$search}%")))
            ->orderBy('code')->orderBy('major')->get()
            ->map(function (Program $program) use ($fees, $default, $levels) {
                $own = $fees->get($program->id, collect());
                $all = $own->firstWhere('grade_level_id', null) ?? ($own->isEmpty() ? $default : null);
                $years = $own->filter(fn (Fee $f) => isset($levels[$f->grade_level_id]))
                    ->mapWithKeys(fn (Fee $f) => [$levels[$f->grade_level_id] => (float) $f->amount])->sortKeys()->all();

                return [
                    'program' => $program,
                    'label' => self::label($program),
                    'evening' => $program->class_schedule === ClassSchedule::Evening,
                    'basis' => ($all ?? $own->first())?->basis ?? FeeBasis::PerUnit,
                    'all' => $all ? (float) $all->amount : null,
                    'years' => $years,
                    'default' => $own->isEmpty(),
                ];
            });
    }

    /** "BSBA - EP FM:::FINANCIAL MANAGEMENT", as the old list writes a course with a major. */
    public static function label(Program $program): string
    {
        return $program->code.(filled($program->major) ? ':::'.$program->major : '');
    }

    /**
     * Sets a course's tuition: one rate for all years ($all) or a rate per year level ($years, year number => amount).
     * Its other tuition rows (no semester / charge-to parameter) are removed; blank everything = use the default list.
     *
     * @param  array<int|string, mixed>  $years
     */
    public function save(SchoolYear $year, Program $program, FeeBasis $basis, mixed $all, array $years): void
    {
        abort_unless($program->department === Department::College, 422);
        $levels = $this->levels();
        $all = filled($all) ? round((float) $all, 2) : null;
        $years = collect($years)->filter(fn ($v) => filled($v))->map(fn ($v) => round((float) $v, 2))
            ->filter(fn ($v, $y) => isset($levels[(int) $y]))->mapWithKeys(fn ($v, $y) => [(int) $y => $v])->all();
        if (collect([$all, ...$years])->filter(fn ($v) => $v !== null && $v < 0)->isNotEmpty()) {
            throw ValidationException::withMessages(['all' => 'Tuition cannot be negative.']);
        }
        if (! in_array($basis, [FeeBasis::PerUnit, FeeBasis::Fixed], true)) {
            throw ValidationException::withMessages(['basis' => 'Fee type is per unit or total tuition.']);
        }

        DB::transaction(function () use ($year, $program, $basis, $all, $years, $levels) {
            $kept = [];
            $set = function (?int $levelId, float $amount) use ($year, $program, $basis, &$kept) {
                $fee = $this->tuitionQuery($year, $program->id)->where('grade_level_id', $levelId)->first()
                    ?? new Fee(['school_year_id' => $year->id, 'category' => FeeCategory::Tuition, 'name' => 'Tuition',
                        'department' => Department::College, 'program_id' => $program->id, 'grade_level_id' => $levelId]);
                $fee->fill(['basis' => $basis, 'amount' => $amount, 'is_active' => true])->save();
                $kept[] = $fee->id;
            };
            if ($all !== null) {
                $set(null, $all);
            }
            foreach ($years as $y => $amount) {
                $set($levels[$y], $amount);
            }
            $this->tuitionQuery($year, $program->id)->whereNotIn('id', $kept)->get()->each->delete();
        });
    }
}
