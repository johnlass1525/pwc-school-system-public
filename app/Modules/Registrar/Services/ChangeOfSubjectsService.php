<?php

namespace App\Modules\Registrar\Services;

use App\Modules\Registrar\Enums\EnrollmentStatus;
use App\Modules\Registrar\Enums\SubjectRemark;
use App\Modules\Registrar\Enums\SubjectTerm;
use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\CurriculumSubject;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Registrar\Models\LoadOverride;
use App\Modules\Registrar\Models\Section;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Models\SubjectChange;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Change of subjects after enrollment: drop / withdraw (or remove a subject enrolled by mistake),
 * and add subjects, also from another course, in a chosen section. Every change needs a reason and
 * is logged in subject_changes (plus the audit log).
 */
class ChangeOfSubjectsService
{
    /** How a drop shows on the TOR, report card and grade sheet. */
    public const DROP_REMARKS = [
        'not_recorded' => 'Do not record grade',
        'dropped' => 'DRP (dropped)',
        'withdrawn' => 'W (withdrawn)',
    ];

    public function __construct(private EnrollmentService $enrollments) {}

    /** Maximum units for the term: an approved override (Override student load), else the curriculum's block load. */
    public function maxUnits(Enrollment $enrollment): ?float
    {
        return $enrollment->max_units !== null ? (float) $enrollment->max_units : $this->curriculumMaxUnits($enrollment);
    }

    /** Units of the student's own block for the year level and semester (the usual maximum), or null. */
    public function curriculumMaxUnits(Enrollment $enrollment): ?float
    {
        if (! $enrollment->curriculum_id) {
            return null;
        }

        $units = CurriculumSubject::query()
            ->for($enrollment->gradeLevel, $enrollment->term->type, $enrollment->curriculum)
            ->with('subject')
            ->get()
            ->sum(fn (CurriculumSubject $line) => (float) $line->subject->units);

        return $units > 0 ? $units : null;
    }

    /** Units of the subjects still on the load (dropped / withdrawn not counted). */
    public function load(Enrollment $enrollment): float
    {
        return $this->active($enrollment)->sum(fn (EnrollmentSubject $s) => $s->unitsEnrolled());
    }

    /** @return Collection<int, EnrollmentSubject> */
    public function active(Enrollment $enrollment): Collection
    {
        return $enrollment->subjects()->with(['subject', 'section', 'enrollment'])->get()->reject->isDropped()->values();
    }

    /** @return Collection<int, ClassSchedule> meetings of a subject in a section this semester */
    public function schedules(Enrollment $enrollment, Subject|int $subject, ?int $sectionId): Collection
    {
        if (! $sectionId) {
            return collect();
        }

        return ClassSchedule::query()->with('room')
            ->where('term_id', $enrollment->term_id)
            ->where('section_id', $sectionId)
            ->where('subject_id', $subject instanceof Subject ? $subject->id : $subject)
            ->orderBy('component')->orderBy('time_from')
            ->get();
    }

    /**
     * Sections offering the subject this semester, block or non-block: on Add subjects every student (irregular too)
     * may take a subject in any section that schedules it (user decision 2026-12-03).
     *
     * @return array<int, string> section id => "EIT1A (Block) · M-W-F 7:30 AM - 8:30 AM · MG 402"
     */
    public function sectionOptions(Enrollment $enrollment, Subject $subject): array
    {
        return ClassSchedule::query()->with(['section', 'room'])
            ->where('term_id', $enrollment->term_id)
            ->where('subject_id', $subject->id)
            ->orderBy('time_from')
            ->get()
            ->groupBy('section_id')
            ->map(fn (Collection $rows) => "{$rows->first()->section->name} ({$rows->first()->section->typeLabel()}) · ".$rows
                ->map(fn (ClassSchedule $s) => trim($s->schedule_text.($s->room ? ' · '.$s->room->code : '')))
                ->implode(' / '))
            ->sort()
            ->all();
    }

    /**
     * Subjects that can be added: from a curriculum (the student's own or another course's), or every
     * active subject of the department. Subjects already on the load are left out.
     *
     * @return array<int, string>
     */
    public function subjectOptions(Enrollment $enrollment, ?Curriculum $curriculum, bool $all): array
    {
        return collect($this->subjectRows($enrollment, $curriculum, $all))
            ->mapWithKeys(fn (array $r) => [$r['id'] => $r['year'] !== null
                ? sprintf('%s · %s - %s (%.1f)', $r['year'], $r['code'], $r['name'], $r['units'])
                : sprintf('%s - %s (%.1f)', $r['code'], $r['name'], $r['units'])])
            ->all();
    }

    /**
     * The subjects of subjectOptions() as rows for the Add page's subject list, each with the number of sections that
     * schedule it this semester.
     *
     * @return array<int, array{id: int, code: string, name: string, units: float, year: ?string, sections: int}>
     */
    public function subjectRows(Enrollment $enrollment, ?Curriculum $curriculum, bool $all): array
    {
        $taken = $this->active($enrollment)->pluck('subject_id');
        // Senior High / College: only subjects some section (block or non-block) offers this semester
        // (see EnrollmentService::requiresSchedule). "Show all" includes other courses' subjects.
        $scheduled = EnrollmentService::requiresSchedule($enrollment->gradeLevel)
            ? EnrollmentService::scheduledSubjectIds($enrollment->term)
            : null;

        if ($all || ! $curriculum) {
            $rows = Subject::query()
                ->where('department', $enrollment->gradeLevel->department)
                ->where('is_active', true)
                ->whereNotIn('id', $taken)
                ->when($scheduled !== null, fn ($q) => $q->whereIn('id', $scheduled))
                ->orderBy('code')->get()
                ->map(fn (Subject $s) => ['id' => $s->id, 'code' => $s->code, 'name' => $s->name, 'units' => (float) $s->units, 'year' => null]);
        } else {
            $rows = $curriculum->subjects()->with(['subject', 'gradeLevel'])
                ->whereNotIn('subject_id', $taken)
                ->when($scheduled !== null, fn ($q) => $q->whereIn('subject_id', $scheduled))
                ->get()
                ->sortBy(fn (CurriculumSubject $l) => [$l->termRank(), $l->sort_order])
                ->map(fn (CurriculumSubject $l) => ['id' => $l->subject_id, 'code' => $l->subject->code, 'name' => $l->subject->name,
                    'units' => (float) $l->subject->units, 'year' => ProspectusService::yearLabel($l->gradeLevel).', '.$l->term_type->getLabel()]);
        }

        $sections = ClassSchedule::query()->where('term_id', $enrollment->term_id)->whereIn('subject_id', $rows->pluck('id'))
            ->selectRaw('subject_id, count(distinct section_id) as sections')->groupBy('subject_id')->pluck('sections', 'subject_id');

        return $rows->map(fn (array $r) => $r + ['sections' => (int) ($sections[$r['id']] ?? 0)])->values()->all();
    }

    /**
     * Give each subject on the load that has no section of its own (and none from the enrollment) the section it is
     * taken in, so the schedule and section/room show on the assessment, the Certification of Registration and the
     * change-of-subjects pages. Used for irregular (non-block) enrollments, whose subjects come from several sections.
     *
     * @return int subjects given a section
     */
    public function assignSections(Enrollment $enrollment): int
    {
        if (! $enrollment->gradeLevel?->department->requiresProgram()) {
            return 0; // Basic Education classes follow the enrollment's section
        }

        $assigned = 0;
        foreach ($this->active($enrollment) as $line) {
            if ($line->effectiveSectionId() && $this->schedules($enrollment, $line->subject_id, $line->effectiveSectionId())->isNotEmpty()) {
                continue;
            }
            if ($section = $this->pickSection($enrollment, $line->subject)) {
                $line->update(['section_id' => $section->id]); // audited
                $assigned++;
            }
        }

        return $assigned;
    }

    /**
     * The section a subject is taken in when none was chosen: among the sections that schedule it this semester (of
     * the curriculum's class, Regular / Evening), the first with a free seat and no time conflict with the student's
     * other classes; non-block sections first, then the emptiest. Falls back to one with a seat, then to any of them.
     */
    public function pickSection(Enrollment $enrollment, Subject $subject): ?Section
    {
        $sectionIds = ClassSchedule::query()
            ->where('term_id', $enrollment->term_id)
            ->where('subject_id', $subject->id)
            ->distinct()
            ->pluck('section_id');

        $candidates = Section::query()
            ->whereIn('id', $sectionIds)
            ->forClassOf($enrollment->curriculum)
            ->get()
            ->map(fn (Section $section) => [
                'section' => $section,
                'size' => $this->classSize($enrollment->term_id, $section->id, $subject->id),
            ])
            ->sortBy(fn (array $c) => [$c['section']->is_block ? 1 : 0, $c['size'], $c['section']->name])
            ->values();

        $hasSeat = fn (array $c) => ! $c['section']->capacity || $c['size'] < $c['section']->capacity;

        return ($candidates->first(fn (array $c) => $hasSeat($c) && $this->conflicts($enrollment, $subject, $c['section']->id) === [])
            ?? $candidates->first($hasSeat)
            ?? $candidates->first())['section'] ?? null;
    }

    /**
     * True when the subject may only be added in a section with its class schedule and the chosen section
     * (or, with none chosen, the student's own section) has none.
     */
    public function needsScheduledSection(Enrollment $enrollment, Subject $subject, ?int $sectionId): bool
    {
        return EnrollmentService::requiresSchedule($enrollment->gradeLevel)
            && $this->schedules($enrollment, $subject, $sectionId ?? $enrollment->section_id)->isEmpty();
    }

    /**
     * Students taking a subject in a section this semester (enrolled, not dropped or withdrawn): those of the section
     * itself and those who take the subject there from another section.
     */
    public function classSize(int $termId, int $sectionId, int $subjectId): int
    {
        return EnrollmentSubject::query()->classRoster()
            ->where('enrollment_subjects.subject_id', $subjectId)->where('enrollments.term_id', $termId)
            ->whereRaw(EnrollmentSubject::CLASS_SECTION.' = ?', [$sectionId])
            ->count();
    }

    /**
     * Refuse a seat in a class that already has as many students as its section's capacity (Senior High / College
     * classes with a schedule; locks the section row so two registrars can't take the last seat together).
     *
     * @throws ValidationException
     */
    private function ensureSeat(Enrollment $enrollment, Subject $subject, ?int $sectionId): void
    {
        $sectionId ??= $enrollment->section_id;
        if (! $sectionId || $this->schedules($enrollment, $subject, $sectionId)->isEmpty()) {
            return;
        }

        $section = Section::query()->whereKey($sectionId)->lockForUpdate()->first();
        if ($section?->capacity && $this->classSize($enrollment->term_id, $section->id, $subject->id) >= $section->capacity) {
            throw ValidationException::withMessages(['section_id' => "{$subject->code} in {$section->name} is full ({$section->capacity} students). Choose another section."]);
        }
    }

    /**
     * Classes of the new subject that overlap the student's other classes this semester.
     *
     * @return array<int, string>
     */
    public function conflicts(Enrollment $enrollment, Subject $subject, ?int $sectionId): array
    {
        $new = $this->schedules($enrollment, $subject, $sectionId ?? $enrollment->section_id);
        if ($new->isEmpty()) {
            return [];
        }

        $messages = [];
        foreach ($this->active($enrollment)->where('subject_id', '!=', $subject->id) as $line) {
            foreach ($this->schedules($enrollment, $line->subject_id, $line->effectiveSectionId()) as $mine) {
                foreach ($new as $other) {
                    if (self::overlap($mine, $other)) {
                        $messages[] = "{$line->subject->code} ({$mine->schedule_text})";
                    }
                }
            }
        }

        return array_values(array_unique($messages));
    }

    /** Two meetings clash: a shared day and overlapping times (a 1st Term and a 2nd Term subject may share a slot). */
    private static function overlap(ClassSchedule $a, ClassSchedule $b): bool
    {
        $sharesDay = array_intersect($a->days ?? [], $b->days ?? []) !== [];
        $overlaps = $a->time_from < $b->time_to && $a->time_to > $b->time_from;
        $differentTerms = $a->subject_term && $b->subject_term && $a->subject_term !== $b->subject_term;

        return $sharesDay && $overlaps && ! $differentTerms;
    }

    /**
     * Advising: the sections that schedule the subject this semester (block and non-block, of the curriculum's class,
     * Regular / Evening), each with its meetings and seats, to choose the one the student takes it in.
     *
     * @return Collection<int, array{section: Section, schedules: Collection<int, ClassSchedule>, taken: int, full: bool}>
     */
    public function sectionChoices(int $termId, Subject|int $subject, ?Curriculum $curriculum): Collection
    {
        $subjectId = $subject instanceof Subject ? $subject->id : (int) $subject;

        return ClassSchedule::query()->with(['section', 'room', 'instructor'])
            ->where('term_id', $termId)
            ->where('subject_id', $subjectId)
            ->whereHas('section', fn ($q) => $q->forClassOf($curriculum))
            ->orderBy('component')->orderBy('time_from')
            ->get()
            ->groupBy('section_id')
            ->map(function (Collection $schedules) use ($termId, $subjectId) {
                $section = $schedules->first()->section;
                $taken = $this->classSize($termId, $section->id, $subjectId);

                return ['section' => $section, 'schedules' => $schedules->values(), 'taken' => $taken, 'full' => (bool) $section->capacity && $taken >= $section->capacity];
            })
            ->sortBy(fn (array $c) => $c['section']->name)
            ->values();
    }

    /**
     * A section choice as shown on the section popups (advising and Add subjects).
     *
     * @param  array{section: Section, schedules: Collection<int, ClassSchedule>, taken: int, full: bool}  $choice
     * @param  array<int, string>  $clashes
     * @return array{label: string, description: string, blocked: bool}
     */
    public static function describeChoice(array $choice, array $clashes): array
    {
        $section = $choice['section'];
        $meetings = $choice['schedules']->map(fn (ClassSchedule $m) => trim($m->schedule_text.($m->room ? ' · '.$m->room->code : '').($m->instructor ? ' · '.$m->instructor->full_name : '')))->implode(' / ');
        $seats = $section->capacity ? "{$choice['taken']}/{$section->capacity} students" : "{$choice['taken']} students";

        return [
            'label' => "{$section->name} ({$section->typeLabel()}{$section->classSuffix()}) · {$seats}".($choice['full'] ? ' · FULL' : ''),
            'description' => $meetings.($clashes ? ' — clashes with '.implode(', ', $clashes) : ''),
            'blocked' => $choice['full'] || $clashes !== [],
        ];
    }

    /**
     * Advising, before the student is enrolled: the chosen classes whose meetings clash with the subject in the section.
     *
     * @param  array<int|string, int|string|null>  $chosen  subject id => section id
     * @return array<int, string> e.g. "GECC 002 (M-W 9:00 AM - 10:30 AM)"
     */
    public function clashesWith(int $termId, array $chosen, int $subjectId, int $sectionId): array
    {
        $meetings = fn (int $subject, int $section) => ClassSchedule::query()->with('subject')
            ->where('term_id', $termId)->where('subject_id', $subject)->where('section_id', $section)->get();
        $new = $meetings($subjectId, $sectionId);

        $messages = [];
        foreach ($chosen as $otherSubject => $otherSection) {
            if ((int) $otherSubject === $subjectId || ! $otherSection) {
                continue;
            }
            foreach ($meetings((int) $otherSubject, (int) $otherSection) as $mine) {
                foreach ($new as $other) {
                    if (self::overlap($mine, $other)) {
                        $messages[] = "{$mine->subject?->code} ({$mine->schedule_text})";
                    }
                }
            }
        }

        return array_values(array_unique($messages));
    }

    /**
     * @param  array<int, int>  $lineIds  enrollment_subjects ids
     * @param  string  $remark  key of DROP_REMARKS
     */
    public function drop(Enrollment $enrollment, array $lineIds, string $remark, string $reason, ?string $approvedOn = null, bool $errorInEnrollment = false): int
    {
        $reason = $this->reason($reason);
        if (! $errorInEnrollment && ! array_key_exists($remark, self::DROP_REMARKS)) {
            throw ValidationException::withMessages(['remark' => 'Choose how the drop shows on records.']);
        }

        $lines = $enrollment->subjects()->with(['subject', 'grades'])->whereIn('id', $lineIds)->get()->reject->isDropped();
        if ($lines->isEmpty()) {
            throw ValidationException::withMessages(['subjects' => 'Tick the subjects to drop.']);
        }
        if ($errorInEnrollment && ($graded = $lines->first(fn (EnrollmentSubject $l) => $l->grades->isNotEmpty() || $l->final_grade !== null))) {
            throw ValidationException::withMessages(['subjects' => "{$graded->subject->code} already has grades, so it can't be removed as an enrollment error. Drop or withdraw it instead."]);
        }

        return DB::transaction(function () use ($enrollment, $lines, $remark, $reason, $approvedOn, $errorInEnrollment) {
            foreach ($lines as $line) {
                if ($errorInEnrollment) {
                    $this->log($enrollment, $line->subject_id, 'remove', null, $line->section_id, $reason, $approvedOn);
                    $line->delete(); // audited

                    continue;
                }

                $line->update([
                    'remark' => $remark === 'withdrawn' ? SubjectRemark::Withdrawn : SubjectRemark::Dropped,
                    'hide_on_records' => $remark === 'not_recorded',
                    'dropped_on' => $approvedOn ?: today()->toDateString(),
                    'drop_reason' => $reason,
                ]);
                $this->log($enrollment, $line->subject_id, $remark === 'withdrawn' ? 'withdraw' : 'drop', $remark, $line->section_id, $reason, $approvedOn);
            }

            return $lines->count();
        });
    }

    /** Undo a drop / withdrawal. */
    public function restore(EnrollmentSubject $line, string $reason): EnrollmentSubject
    {
        $reason = $this->reason($reason);
        if (! $line->isDropped()) {
            throw ValidationException::withMessages(['subjects' => 'That subject is not dropped.']);
        }

        return DB::transaction(function () use ($line, $reason) {
            $line->update(['remark' => null, 'hide_on_records' => false, 'dropped_on' => null, 'drop_reason' => null]);
            app(GradingService::class)->recomputeFinal($line->refresh());
            $this->log($line->enrollment, $line->subject_id, 'restore', null, $line->section_id, $reason, null);

            return $line;
        });
    }

    /**
     * Add a subject (own curriculum, another course, or any subject) in a section.
     *
     * @throws ValidationException
     */
    public function add(
        Enrollment $enrollment,
        Subject $subject,
        ?Section $section,
        string $reason,
        ?string $approvedOn = null,
        ?string $prerequisiteOverride = null,
    ): EnrollmentSubject {
        $reason = $this->reason($reason);

        if ($section && $section->school_year_id !== $enrollment->term->school_year_id) {
            throw ValidationException::withMessages(['section_id' => 'That section belongs to another school year.']);
        }

        $existing = $enrollment->subjects()->where('subject_id', $subject->id)->first();
        if ($existing && ! $existing->isDropped()) {
            throw ValidationException::withMessages(['subject_id' => "{$subject->code} is already on the load."]);
        }

        $max = $this->maxUnits($enrollment);
        $after = $this->load($enrollment) + (float) $subject->units;
        if ($max !== null && $after > $max) {
            throw ValidationException::withMessages(['subject_id' => sprintf('The load would be %.1f units, over the maximum of %.1f allowed this term. Raise the maximum on Override student load first.', $after, $max)]);
        }

        $sectionId = $section?->id;
        if ($this->needsScheduledSection($enrollment, $subject, $sectionId)) {
            throw ValidationException::withMessages(['section_id' => ($sectionId ? 'That section has' : 'The student\'s own section has')
                ." no class schedule for {$subject->code} this semester. Choose a section that offers it."]);
        }

        if ($clash = $this->conflicts($enrollment, $subject, $sectionId)) {
            throw ValidationException::withMessages(['section_id' => 'Schedule conflict with '.implode(', ', $clash).'. Choose another section.']);
        }

        // 1st / 2nd Term from the class schedule of the chosen section, when it has one.
        $term = $this->schedules($enrollment, $subject, $sectionId ?? $enrollment->section_id)->first()?->subject_term;
        $sectionId = $sectionId && $sectionId !== $enrollment->section_id ? $sectionId : null;

        return DB::transaction(function () use ($enrollment, $subject, $sectionId, $reason, $approvedOn, $prerequisiteOverride, $existing, $term) {
            $this->ensureSeat($enrollment, $subject, $sectionId);
            if ($existing) {
                // Taking back a dropped subject.
                $existing->update(['remark' => null, 'hide_on_records' => false, 'dropped_on' => null, 'drop_reason' => null, 'section_id' => $sectionId]);
                $line = $existing;
            } else {
                $this->enrollments->addSubject($enrollment, $subject, $prerequisiteOverride, $term instanceof SubjectTerm ? $term : null);
                $line = $enrollment->subjects()->where('subject_id', $subject->id)->firstOrFail();
                if ($sectionId) {
                    $line->update(['section_id' => $sectionId]);
                }
            }

            $this->log($enrollment, $subject->id, 'add', null, $sectionId, $reason, $approvedOn);

            return $line->refresh();
        });
    }

    /**
     * Override student load: set the maximum units for this term (null = back to the curriculum maximum).
     * Needs the approval details; logged in load_overrides and the audit log.
     */
    public function overrideMaxUnits(Enrollment $enrollment, mixed $newMax, ?string $approvalNo, string $approvedBy, string $approvedOn): Enrollment
    {
        $new = filled($newMax) ? round((float) $newMax, 1) : null;
        if ($new !== null && ($new <= 0 || $new > 60)) {
            throw ValidationException::withMessages(['new_max' => 'Enter between 0.5 and 60 units.']);
        }
        $load = $this->load($enrollment);
        $effective = $new ?? $this->curriculumMaxUnits($enrollment);
        if ($effective !== null && $effective < $load) {
            throw ValidationException::withMessages(['new_max' => sprintf('The student already carries %.1f units; the maximum cannot be lower. Drop subjects first.', $load)]);
        }
        if (blank(trim($approvedBy))) {
            throw ValidationException::withMessages(['approved_by' => 'Enter who approved the overload.']);
        }

        return DB::transaction(function () use ($enrollment, $new, $approvalNo, $approvedBy, $approvedOn) {
            LoadOverride::query()->create([
                'enrollment_id' => $enrollment->id,
                'previous_max' => $this->maxUnits($enrollment),
                'new_max' => $new,
                'approval_no' => filled($approvalNo) ? trim($approvalNo) : null,
                'approved_by' => trim($approvedBy),
                'approved_on' => $approvedOn,
                'changed_by' => auth()->id(),
            ]);
            $enrollment->update(['max_units' => $new]); // audited

            return $enrollment->refresh();
        });
    }

    /**
     * The student's current load as shown on the change-of-subjects pages and the printed load: subjects carried with
     * the part enrolled, units, section, schedule and room.
     *
     * @return array<int, array{id: int, code: string, title: string, part: string, units: float, section: string, schedule: string, room: string}>
     */
    public function loadRows(Enrollment $enrollment): array
    {
        return $this->active($enrollment)->map(function (EnrollmentSubject $line) use ($enrollment) {
            $meetings = $this->schedules($enrollment, $line->subject_id, $line->effectiveSectionId());

            return [
                'id' => $line->id,
                'code' => $line->subject->code,
                'title' => $line->subject->name,
                'part' => $line->partLabel(),
                'units' => $line->unitsEnrolled(),
                'section' => $line->section?->name ?? $enrollment->section?->name ?? '-',
                'schedule' => $meetings->map(fn (ClassSchedule $s) => $s->schedule_text)->implode('; ') ?: 'Not scheduled',
                'room' => $meetings->map(fn (ClassSchedule $s) => $s->room?->code ?? 'TBA')->unique()->implode(', ') ?: '-',
            ];
        })->values()->all();
    }

    /**
     * Change schedule: take a subject on the load in another section that schedules it this semester (no clash with
     * the student's other classes). Logged as "Changed schedule".
     *
     * @throws ValidationException
     */
    public function changeSchedule(EnrollmentSubject $line, Section $section, string $reason, ?string $approvedOn = null): EnrollmentSubject
    {
        $reason = $this->reason($reason);
        $enrollment = $line->enrollment;
        if ($line->isDropped()) {
            throw ValidationException::withMessages(['line_id' => "{$line->subject->code} is dropped; restore it first."]);
        }
        if ($section->id === $line->effectiveSectionId()) {
            throw ValidationException::withMessages(['section_id' => "{$line->subject->code} is already taken in {$section->name}."]);
        }
        $meetings = $this->schedules($enrollment, $line->subject, $section->id);
        if ($meetings->isEmpty()) {
            throw ValidationException::withMessages(['section_id' => "{$section->name} has no class schedule for {$line->subject->code} this semester."]);
        }
        if ($clash = $this->conflicts($enrollment, $line->subject, $section->id)) {
            throw ValidationException::withMessages(['section_id' => 'Schedule conflict with '.implode(', ', $clash).'. Choose another section.']);
        }

        return DB::transaction(function () use ($line, $section, $enrollment, $meetings, $reason, $approvedOn) {
            $this->ensureSeat($enrollment, $line->subject, $section->id);
            $line->update([
                'section_id' => $section->id === $enrollment->section_id ? null : $section->id,
                'term' => $meetings->first()->subject_term ?? $line->term,
            ]); // audited
            $this->log($enrollment, $line->subject_id, 'schedule', null, $section->id, $reason, $approvedOn);

            return $line->refresh();
        });
    }

    /**
     * Re-assign units enrolled: take the lecture only, the laboratory only, or both (null). The units counted for the
     * load and tuition follow; going back to more units may not pass the maximum load. Logged with the part as remark.
     *
     * @throws ValidationException
     */
    public function setPart(EnrollmentSubject $line, ?string $part, string $reason, ?string $approvedOn = null): EnrollmentSubject
    {
        $reason = $this->reason($reason);
        $part = filled($part) ? $part : null;
        $subject = $line->subject;
        if ($part !== null && ! array_key_exists($part, EnrollmentSubject::PARTS)) {
            throw ValidationException::withMessages(['part' => 'Choose Lecture + Lab, Lecture only or Lab only.']);
        }
        if (($part === 'lec' && (float) $subject->lec_units <= 0) || ($part === 'lab' && (float) $subject->lab_units <= 0)) {
            throw ValidationException::withMessages(['part' => "{$subject->code} has no ".($part === 'lec' ? 'lecture' : 'laboratory').' units.']);
        }
        if ($part === $line->part) {
            throw ValidationException::withMessages(['part' => "{$subject->code} is already enrolled as {$line->partLabel()}."]);
        }

        $enrollment = $line->enrollment;
        $after = $this->load($enrollment) - $line->unitsEnrolled() + (new EnrollmentSubject(['part' => $part]))->setRelation('subject', $subject)->unitsEnrolled();
        $max = $this->maxUnits($enrollment);
        if ($max !== null && $after > $max) {
            throw ValidationException::withMessages(['part' => sprintf('The load would be %.1f units, over the maximum of %.1f. Raise it on Override student load first.', $after, $max)]);
        }

        return DB::transaction(function () use ($line, $part, $enrollment, $reason, $approvedOn) {
            $line->update(['part' => $part]); // audited
            $this->log($enrollment, $line->subject_id, 'part', $part ?? 'both', $line->section_id, $reason, $approvedOn);

            return $line->refresh();
        });
    }

    /**
     * Move students: enrollments of one section to another of the same school year, year level and course, and the same
     * type (block / non-block), if it has room. Subjects taken in another section keep it. The move is noted on the
     * enrollment's remarks and in the audit log.
     *
     * @param  array<int, int|string>  $enrollmentIds
     * @return int students moved
     *
     * @throws ValidationException
     */
    public function moveStudents(Section $from, Section $to, array $enrollmentIds, string $reason): int
    {
        $reason = $this->reason($reason);
        if ($from->is($to)) {
            throw ValidationException::withMessages(['to_section_id' => 'Choose a different section to move to.']);
        }
        if ($from->school_year_id !== $to->school_year_id || $from->grade_level_id !== $to->grade_level_id
            || ($from->program_id && $to->program_id && $from->program_id !== $to->program_id)) {
            throw ValidationException::withMessages(['to_section_id' => "{$to->name} is not of the same school year, year level and course."]);
        }
        if ((bool) $from->is_block !== (bool) $to->is_block) {
            throw ValidationException::withMessages(['to_section_id' => "{$from->name} is {$from->typeLabel()} and {$to->name} is {$to->typeLabel()}; move students between sections of the same type."]);
        }

        $enrollments = Enrollment::query()->where('section_id', $from->id)->whereIn('id', $enrollmentIds)->get();
        if ($enrollments->isEmpty()) {
            throw ValidationException::withMessages(['enrollment_ids' => 'Tick the students to move.']);
        }

        return DB::transaction(function () use ($from, $to, $enrollments, $reason) {
            Section::query()->whereKey($to->id)->lockForUpdate()->first();
            foreach ($enrollments->groupBy('term_id') as $termEnrollments) {
                $term = $termEnrollments->first()->term;
                if ($to->enrolledCount($term) + $termEnrollments->count() > $to->capacity) {
                    throw ValidationException::withMessages(['to_section_id' => sprintf('%s has room for %d more (capacity %d).', $to->name, max(0, $to->capacity - $to->enrolledCount($term)), $to->capacity)]);
                }
            }

            $note = sprintf('Moved from %s to %s on %s: %s', $from->name, $to->name, today()->format('M j, Y'), $reason);
            foreach ($enrollments as $enrollment) {
                $remarks = trim(($enrollment->remarks ? $enrollment->remarks."\n" : '').$note);
                $enrollment->update(['section_id' => $to->id, 'remarks' => mb_strlen($remarks) > 255 ? mb_substr($note, 0, 255) : $remarks]); // audited
                // A subject already taken in the new section no longer needs its own section.
                $enrollment->subjects()->where('section_id', $to->id)->update(['section_id' => null]);
            }

            return $enrollments->count();
        });
    }

    /** @return Collection<int, SubjectChange> */
    public function history(Enrollment $enrollment): Collection
    {
        return SubjectChange::query()->with(['subject', 'section', 'changer'])->where('enrollment_id', $enrollment->id)->latest('id')->get();
    }

    private function reason(string $reason): string
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 5) {
            throw ValidationException::withMessages(['reason' => 'Give the reason (at least 5 characters).']);
        }

        return $reason;
    }

    private function log(Enrollment $enrollment, int $subjectId, string $action, ?string $remark, ?int $sectionId, string $reason, ?string $approvedOn): void
    {
        SubjectChange::query()->create([
            'enrollment_id' => $enrollment->id,
            'subject_id' => $subjectId,
            'action' => $action,
            'remark' => $remark,
            'section_id' => $sectionId,
            'reason' => mb_substr($reason, 0, 255),
            'approved_on' => $approvedOn ?: today()->toDateString(),
            'changed_by' => auth()->id(),
        ]);
    }
}
