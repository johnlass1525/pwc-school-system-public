<?php

namespace App\Modules\Registrar\Services;

use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\CurriculumSubject;
use App\Modules\Registrar\Models\GradeLevel;
use Illuminate\Support\Collection;

/**
 * A curriculum laid out as the printed prospectus: year → semester → subjects with
 * lecture/lab hours and units, prerequisites, per-term totals and total academic units.
 */
class ProspectusService
{
    private const ORDINALS = [1 => 'First', 2 => 'Second', 3 => 'Third', 4 => 'Fourth', 5 => 'Fifth', 6 => 'Sixth'];

    /** @return array<string, mixed> */
    public function build(Curriculum $curriculum): array
    {
        $curriculum->loadMissing('program');

        $rows = $curriculum->subjects()
            ->with(['subject', 'gradeLevel', 'prerequisites', 'corequisites', 'standingLevel', 'options'])
            ->get()
            ->sortBy(fn (CurriculumSubject $r) => [$r->termRank(), $r->sort_order, $r->id]);

        $years = $rows
            ->groupBy(fn (CurriculumSubject $r) => $r->grade_level_id)
            ->map(fn (Collection $yearRows) => [
                'label' => self::yearLabel($yearRows->first()->gradeLevel),
                'terms' => $yearRows
                    ->groupBy(fn (CurriculumSubject $r) => $r->term_type->value)
                    ->map(fn (Collection $termRows) => $this->term($termRows))
                    ->values()
                    ->all(),
            ])
            ->values();

        $allTerms = $years->flatMap(fn ($y) => $y['terms']);

        return [
            'curriculum' => $curriculum,
            'department_line' => mb_strtoupper($curriculum->department->getLabel().' '.$curriculum->class_schedule->getLabel()), // "COLLEGE REGULAR"
            'years' => $years->all(),
            'total_units' => $allTerms->sum(fn ($t) => $t['totals']['units']),
            'total_lec_units' => $allTerms->sum(fn ($t) => $t['totals']['lec_units']),
            'total_lab_units' => $allTerms->sum(fn ($t) => $t['totals']['lab_units']),
            'total_subjects' => $rows->count(),
            'showTerm' => $rows->contains(fn (CurriculumSubject $r) => $r->term !== null),
            // ":ELECTIVE SUBJECT LIST:" — slot title => "CODE(Title) , CODE(Title)"
            'electives' => $rows->filter(fn (CurriculumSubject $r) => $r->options->isNotEmpty())
                ->mapWithKeys(fn (CurriculumSubject $r) => [
                    $r->subject->name => $r->options->sortBy('pivot.id')->map(fn ($o) => "{$o->code}({$o->name})")->implode(' , '),
                ])
                ->all(),
        ];
    }

    /** @param  Collection<int, CurriculumSubject>  $rows */
    private function term(Collection $rows): array
    {
        $type = $rows->first()->term_type;

        $subjects = $rows->map(fn (CurriculumSubject $r) => [
            'id' => $r->id,
            'subject_id' => $r->subject_id,
            'order' => $r->sort_order,
            'code' => $r->subject->code,
            'term' => $r->term?->getLabel(),
            'name' => $r->subject->name,
            'group' => $r->subject->subject_group,
            'lec_hours' => (float) $r->subject->lec_hours,
            'lab_hours' => (float) $r->subject->lab_hours,
            'lec_units' => (float) $r->subject->lec_units,
            'lab_units' => (float) $r->subject->lab_units,
            'prerequisites' => $r->requirementText(),
        ])->values();

        return [
            'type' => $type,
            'label' => self::termLabel($type),
            'centered' => $type === TermType::Summer, // printed as a centered "SUMMER" heading
            'subjects' => $subjects->all(),
            'totals' => [
                'lec_hours' => $subjects->sum('lec_hours'),
                'lab_hours' => $subjects->sum('lab_hours'),
                'lec_units' => $subjects->sum('lec_units'),
                'lab_units' => $subjects->sum('lab_units'),
                'units' => $subjects->sum('lec_units') + $subjects->sum('lab_units'),
            ],
        ];
    }

    /** "1st Year College" → "First Year"; "Grade 11" stays. */
    public static function yearLabel(GradeLevel $level): string
    {
        if (preg_match('/^(\d+)(st|nd|rd|th)\s+Year/i', $level->name, $m)) {
            return (self::ORDINALS[(int) $m[1]] ?? $m[1].$m[2]).' Year';
        }

        return $level->name;
    }

    public static function termLabel(TermType $type): string
    {
        return match ($type) {
            TermType::FirstSemester => 'First Semester',
            TermType::SecondSemester => 'Second Semester',
            TermType::Summer => 'SUMMER',
            TermType::FullYear => 'Full Year',
        };
    }
}
