<?php

namespace App\Modules\Registrar\Services;

use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Registrar\Models\MinimumSubjectCapacity;
use App\Modules\Registrar\Models\Section;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SubjectCapacityService
{
    /** @return Builder<ClassSchedule> */
    public function offerings(): Builder
    {
        $representatives = ClassSchedule::query()->selectRaw('min(id)')->groupBy('term_id', 'section_id', 'subject_id');
        $roster = EnrollmentSubject::query()->classRoster()->selectRaw('count(*)')
            ->whereColumn('enrollment_subjects.subject_id', 'class_schedules.subject_id')
            ->whereColumn('enrollments.term_id', 'class_schedules.term_id')
            ->whereRaw(EnrollmentSubject::CLASS_SECTION.' = class_schedules.section_id');

        return ClassSchedule::query()->whereIn('class_schedules.id', $representatives)
            ->whereHas('section', fn (Builder $query): Builder => $query->whereNull('sections.deleted_at'))
            ->leftJoin('minimum_subject_capacities as minimums', fn ($join) => $join
                ->on('minimums.term_id', '=', 'class_schedules.term_id')
                ->on('minimums.section_id', '=', 'class_schedules.section_id')
                ->on('minimums.subject_id', '=', 'class_schedules.subject_id'))
            ->select('class_schedules.*', 'minimums.minimum_students')->addSelect(['enrolled_students' => $roster])
            ->with(['term.schoolYear', 'section', 'subject'])->withCasts(['minimum_students' => 'integer', 'enrolled_students' => 'integer']);
    }

    public function setMinimum(ClassSchedule $schedule, ?int $minimum): void
    {
        DB::transaction(function () use ($schedule, $minimum): void {
            $section = Section::query()->lockForUpdate()->find($schedule->section_id);
            $offering = ClassSchedule::query()->lockForUpdate()->find($schedule->id);
            if ($section === null || $offering === null || $offering->section_id !== $section->id
                || $offering->term_id !== $schedule->term_id || $offering->subject_id !== $schedule->subject_id) {
                throw ValidationException::withMessages(['minimum_students' => 'The class offering changed. Refresh the list and select the class again.']);
            }

            $capacity = $section->capacity ?: 65535;
            if ($minimum !== null && ($minimum < 1 || $minimum > $capacity)) {
                throw ValidationException::withMessages(['minimum_students' => "Enter a minimum between 1 and the section capacity of {$capacity}."]);
            }

            $key = $offering->only(['term_id', 'section_id', 'subject_id']);
            if ($minimum === null) {
                MinimumSubjectCapacity::query()->where($key)->first()?->delete();
            } else {
                MinimumSubjectCapacity::query()->updateOrCreate($key, ['minimum_students' => $minimum]);
            }
        }, attempts: 3);
    }
}
