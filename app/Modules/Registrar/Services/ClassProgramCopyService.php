<?php

namespace App\Modules\Registrar\Services;

use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Models\Section;
use App\Modules\Registrar\Models\Term;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Copy class programs (Registrar > Copy class programs): every section's class schedules of one school year and
 * semester into another of the same kind (e.g. 2026-2027 1st Semester to 2027-2028 1st Semester). Sections are
 * reused in the target school year when one with the same year level, course and name exists, else created with the
 * same type (block / non-block), capacity and adviser. Each schedule goes through the class schedule checks, so one
 * already there or clashing with the target's schedules is skipped and listed.
 */
class ClassProgramCopyService
{
    public function __construct(private ClassScheduleService $schedules) {}

    /** @return Collection<int, ClassSchedule> the source schedules, optionally of one course only */
    public function sourceSchedules(Term $from, ?int $programId = null): Collection
    {
        return ClassSchedule::query()->with(['section', 'subject'])
            ->where('term_id', $from->id)
            ->when($programId, fn ($q) => $q->whereHas('section', fn ($s) => $s->where('program_id', $programId)))
            ->orderBy('section_id')->orderBy('time_from')
            ->get();
    }

    /**
     * @return array{sections_created: int, sections_reused: int, copied: int, skipped: array<int, string>}
     *
     * @throws ValidationException
     */
    public function copy(Term $from, Term $to, ?int $programId = null, bool $withInstructors = true): array
    {
        if ($from->is($to)) {
            throw ValidationException::withMessages(['to_term_id' => 'Choose a different school year or semester to copy to.']);
        }
        if ($from->type !== $to->type) {
            throw ValidationException::withMessages(['to_term_id' => "Copy to the same kind of term ({$from->type->getLabel()}): its subjects are the ones on the class programs."]);
        }

        $source = $this->sourceSchedules($from, $programId);
        if ($source->isEmpty()) {
            throw ValidationException::withMessages(['from_term_id' => "No class schedules in {$from->name} to copy."]);
        }

        return DB::transaction(function () use ($source, $to, $withInstructors) {
            $report = ['sections_created' => 0, 'sections_reused' => 0, 'copied' => 0, 'skipped' => []];
            $targets = [];

            foreach ($source as $schedule) {
                $sectionId = $schedule->section_id;
                if (! isset($targets[$sectionId])) {
                    [$targets[$sectionId], $created] = $this->targetSection($schedule->section, $to);
                    $report[$created ? 'sections_created' : 'sections_reused']++;
                }

                try {
                    $this->schedules->save([
                        'term_id' => $to->id,
                        'section_id' => $targets[$sectionId]->id,
                        'subject_id' => $schedule->subject_id,
                        'curriculum_id' => $schedule->curriculum_id,
                        'subject_term' => $schedule->subject_term?->value,
                        'days' => $schedule->days ?? [],
                        'time_from' => $schedule->time_from,
                        'time_to' => $schedule->time_to,
                        'room_id' => $schedule->room_id,
                        'instructor_id' => $withInstructors ? $schedule->instructor_id : null,
                        'offering_type' => $schedule->offering_type?->value ?? 'regular',
                        'is_requested' => (bool) $schedule->is_requested,
                    ]);
                    $report['copied']++;
                } catch (ValidationException $e) {
                    $report['skipped'][] = sprintf('%s %s %s: %s', $schedule->section->name, $schedule->subject->code,
                        $schedule->schedule_text, collect($e->errors())->flatten()->first());
                }
            }

            return $report;
        });
    }

    /** @return array{0: Section, 1: bool} the section to use in the target school year, and whether it was created */
    private function targetSection(Section $section, Term $to): array
    {
        $existing = Section::query()
            ->where('school_year_id', $to->school_year_id)
            ->where('grade_level_id', $section->grade_level_id)
            ->where('name', $section->name)
            ->where(fn ($q) => $q->whereNull('program_id')->orWhere('program_id', $section->program_id))
            ->first();
        if ($existing) {
            return [$existing, false];
        }

        return [Section::query()->create([
            'school_year_id' => $to->school_year_id,
            'grade_level_id' => $section->grade_level_id,
            'program_id' => $section->program_id,
            'name' => $section->name,
            'is_block' => $section->is_block,
            'adviser_name' => $section->adviser_name,
            'capacity' => $section->capacity,
        ]), true];
    }
}
