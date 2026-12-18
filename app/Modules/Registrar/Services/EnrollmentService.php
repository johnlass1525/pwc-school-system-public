<?php

namespace App\Modules\Registrar\Services;

use App\Modules\Accounting\Services\EnrollmentClearanceService;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\EnrollmentStatus;
use App\Modules\Registrar\Enums\LoadType;
use App\Modules\Registrar\Enums\SubjectRemark;
use App\Modules\Registrar\Enums\SubjectTerm;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\CurriculumSubject;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Registrar\Models\GradeLevel;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\Section;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Models\Term;
use App\Modules\Students\Enums\StudentStatus;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Services\StudentService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EnrollmentService
{
    /** @var array<string, string> subjects left out of the last enroll() for unmet prerequisites */
    private array $skipped = [];

    /** @var array<int, string> subject codes left out of the last enroll() for having no class schedule */
    private array $unscheduled = [];

    public function __construct(private PrerequisiteService $prerequisites) {}

    /**
     * Senior High and College enroll only subjects with a class schedule this semester (a section offers them),
     * when curriculum.subjects_require_schedule is on.
     */
    public static function requiresSchedule(GradeLevel|Department|null $level): bool
    {
        $department = $level instanceof GradeLevel ? $level->department : $level;

        return (bool) config('curriculum.subjects_require_schedule') && (bool) $department?->requiresProgram();
    }

    /**
     * Regular / Evening (College): a student enrolls in a section of the class of their curriculum.
     *
     * @throws ValidationException
     */
    public static function checkSectionClass(?Curriculum $curriculum, ?Section $section): void
    {
        $class = Section::classFor($curriculum);
        if (! $section || ! $class || $section->class_schedule === $class) {
            return;
        }

        throw ValidationException::withMessages(['section_id' => "{$section->name} is a {$section->class_schedule->getLabel()} section; "
            ."this student follows the {$class->getLabel()} curriculum. Choose a {$class->getLabel()} section."]);
    }

    /**
     * Senior High / College: a block-load student enrolls in a block section, an irregular student in a non-block
     * section (user decision 2026-12-03).
     *
     * @throws ValidationException
     */
    public static function checkSectionType(GradeLevel $level, ?Section $section, bool $blockLoad): void
    {
        if (! $section || ! $level->department->requiresProgram() || $section->is_block === $blockLoad) {
            return;
        }

        throw ValidationException::withMessages(['section_id' => $blockLoad
            ? "{$section->name} is a non-block section. A block-load student enrolls in a block section."
            : "{$section->name} is a block section. An irregular student enrolls in a non-block section (or none)."]);
    }

    /**
     * Subjects with a class schedule this semester, in the given section or in any section (only block or only
     * non-block sections when $blockSections is given).
     *
     * @return Collection<int, int> subject ids
     */
    public static function scheduledSubjectIds(Term $term, ?Section $section = null, ?bool $blockSections = null): Collection
    {
        return ClassSchedule::query()
            ->where('term_id', $term->id)
            ->when($section, fn ($q) => $q->where('section_id', $section->id))
            ->when($blockSections !== null, fn ($q) => $q->whereHas('section', fn ($s) => $s->where('is_block', $blockSections)))
            ->distinct()
            ->pluck('subject_id')
            ->map(fn ($id) => (int) $id);
    }

    /**
     * Enroll a student for a term and load the subjects from the curriculum.
     *
     * Senior High / College: subjects come from a curriculum version. It is, in order: the one given,
     * the student's own curriculum (same program), or the program's newest active curriculum.
     * The student's program/curriculum is updated to match (first enrollment or a program shift).
     *
     * Block section (no $subjectIds): all curriculum subjects of the year level and semester.
     * Irregular ($subjectIds given, SHS/College): exactly the chosen subjects; each must be in the
     * student's curriculum for this semester, not yet passed, with prerequisites met.
     *
     * Irregular, advised per subject: $subjectSections gives the section each subject is taken in (chosen on the
     * advising popup); subjects without one get a section picked for them (ChangeOfSubjectsService::assignSections()).
     *
     * @param  array<int, int|string>|null  $subjectIds
     * @param  array<int|string, int|string|null>  $subjectSections  subject id => section id
     *
     * @throws ValidationException when a business rule is broken (messages keyed by form field)
     */
    public function enroll(Student $student, Term $term, GradeLevel $level, ?Program $program = null, ?Section $section = null, ?Curriculum $curriculum = null, ?array $subjectIds = null, array $subjectSections = []): Enrollment
    {
        $this->validate($student, $term, $level, $program, $section);
        self::checkSectionType($level, $section, $subjectIds === null);
        if ($subjectIds === null && ! $section && $level->department->requiresProgram() && config('curriculum.block_requires_section')) {
            // Block section: the section's class program gives the schedules and rooms.
            throw ValidationException::withMessages(['section_id' => 'Choose the section for a block-section enrollment (or enroll as irregular).']);
        }
        $curriculum = $this->resolveCurriculum($student, $level, $program, $curriculum);
        self::checkSectionClass($curriculum, $section);

        if ($subjectIds !== null) {
            return $this->enrollIrregular($student, $term, $level, $program, $section, $curriculum, $subjectIds, $subjectSections);
        }

        return DB::transaction(function () use ($student, $term, $level, $program, $section, $curriculum) {
            if ($section) {
                // Lock the section so two enrollments can't both take the last seat.
                Section::query()->whereKey($section->id)->lockForUpdate()->first();
                if ($section->enrolledCount($term) >= $section->capacity) {
                    throw ValidationException::withMessages(['section_id' => "Section {$section->name} is full ({$section->capacity} students)."]);
                }
            }

            // First enrollment: a temporary student gets the official student number.
            app(StudentService::class)->makeOfficial($student);

            $enrollment = Enrollment::query()->create([
                'student_id' => $student->id,
                'term_id' => $term->id,
                'grade_level_id' => $level->id,
                'program_id' => $program?->id,
                'curriculum_id' => $curriculum?->id,
                'section_id' => $section?->id,
                'load_type' => LoadType::Block,
                'status' => EnrollmentStatus::Enrolled,
                'enrolled_at' => now(),
            ]);
            app(EnrollmentClearanceService::class)->link($enrollment); // downpayments paid before enrolling

            // Load the term's subjects; leave out those whose prerequisites aren't passed yet.
            $this->skipped = [];
            $this->unscheduled = [];
            $passed = $curriculum ? $this->prerequisites->passedSubjectIds($student) : collect();
            // Subjects the section's class program schedules (any section when none is chosen yet); any other is refused below.
            $scheduled = self::requiresSchedule($level) ? self::scheduledSubjectIds($term, $section) : null;

            $rows = CurriculumSubject::query()
                ->for($level, $term->type, $curriculum)
                ->with(['subject', 'prerequisites', 'corequisites', 'standingLevel'])
                ->get()
                ->filter(function (CurriculumSubject $row) use ($student, $passed, $scheduled, $level) {
                    if ($scheduled !== null && ! $scheduled->contains($row->subject_id)) {
                        $this->unscheduled[] = $row->subject->code;

                        return false;
                    }
                    $missing = $this->prerequisites->missing($student, $row, $passed, $level);
                    if ($missing !== []) {
                        $this->skipped[$row->subject->code] = implode(', ', $missing);

                        return false;
                    }

                    return true;
                });

            // Co-requisites: a subject stays only when each co-requisite is passed or loaded with it.
            do {
                $load = $rows->pluck('subject_id');
                $before = $rows->count();
                $rows = $rows->filter(function (CurriculumSubject $row) use ($student, $passed, $level, $load) {
                    $missing = $this->prerequisites->missing($student, $row, $passed, $level, $load);
                    if ($missing !== []) {
                        $this->skipped[$row->subject->code] = implode(', ', $missing);

                        return false;
                    }

                    return true;
                });
            } while ($rows->count() !== $before);

            foreach ($rows as $row) {
                $enrollment->subjects()->firstOrCreate(['subject_id' => $row->subject_id], ['term' => $row->term]);
            }

            // Every subject of the load needs a class schedule (a section offering it) before the student can enroll.
            if ($this->unscheduled !== []) {
                $codes = implode(', ', $this->unscheduled);
                throw ValidationException::withMessages(['section_id' => ($section ? "Section {$section->name} has" : 'No section has')
                    ." no class schedule yet for {$codes} this semester. Set up the class program first; the student can't be enrolled until every subject has a schedule."]);
            }

            if ($curriculum && ((int) $student->program_id !== (int) $program?->id || (int) $student->curriculum_id !== $curriculum->id)) {
                $student->update(['program_id' => $program?->id, 'curriculum_id' => $curriculum->id]); // audited
            }
            $this->syncStanding($student, $level);

            return $enrollment;
        });
    }

    /** The student's year level standing follows their latest enrollment. */
    private function syncStanding(Student $student, GradeLevel $level): void
    {
        if ((int) $student->grade_level_id !== $level->id) {
            $student->update(['grade_level_id' => $level->id]); // audited
        }
    }

    /**
     * Subjects an irregular student may choose this semester: the curriculum's subjects for this
     * semester type across all year levels, minus those already passed. Each row says whether
     * prerequisites are met and whether it belongs to the student's own year level.
     *
     * @return Collection<int, array{line: CurriculumSubject, unmet: string, own_level: bool}>
     */
    public function offerableSubjects(Student $student, Curriculum $curriculum, Term $term, ?GradeLevel $level = null): Collection
    {
        $passed = $this->prerequisites->passedSubjectIds($student);
        // Subjects some section (block or non-block) schedules this semester; advising picks the section per subject.
        $scheduled = self::requiresSchedule($level?->department ?? $curriculum->department) ? self::scheduledSubjectIds($term) : null;

        return $curriculum->subjects()
            ->with(['subject', 'gradeLevel', 'prerequisites', 'corequisites', 'standingLevel'])
            ->when($term->type !== TermType::FullYear, fn ($q) => $q->where('term_type', $term->type))
            ->get()
            ->reject(fn (CurriculumSubject $line) => $passed->contains($line->subject_id))
            ->reject(fn (CurriculumSubject $line) => $scheduled !== null && ! $scheduled->contains($line->subject_id))
            ->sortBy(fn (CurriculumSubject $line) => [$line->termRank(), $line->sort_order, $line->id])
            ->map(fn (CurriculumSubject $line) => [
                'line' => $line,
                'unmet' => implode(', ', $this->prerequisites->missing($student, $line, $passed, $level)),
                'own_level' => $level !== null && $line->grade_level_id === $level->id,
            ])
            ->values();
    }

    /** @param  array<int, int|string>  $subjectIds */
    /**
     * Maximum units a student may carry in a semester: the units of the curriculum's block for the year level and
     * semester (as on Add subjects). Null when the curriculum has no subjects there. Raised per enrollment on
     * Override student load.
     */
    public function maxLoad(GradeLevel $level, Term $term, ?Curriculum $curriculum): ?float
    {
        if (! $curriculum) {
            return null;
        }

        $units = CurriculumSubject::query()->for($level, $term->type, $curriculum)->with('subject')->get()
            ->sum(fn (CurriculumSubject $line) => (float) $line->subject->units);

        return $units > 0 ? round($units, 1) : null;
    }

    /** @param  array<int|string, int|string|null>  $subjectSections  subject id => section id */
    private function enrollIrregular(Student $student, Term $term, GradeLevel $level, ?Program $program, ?Section $section, ?Curriculum $curriculum, array $subjectIds, array $subjectSections = []): Enrollment
    {
        if (! $curriculum || ! $level->department->requiresProgram()) {
            throw ValidationException::withMessages(['load_type' => 'Choosing subjects is for Senior High and College students.']);
        }

        $subjectIds = array_values(array_unique(array_map('intval', $subjectIds)));
        if ($subjectIds === []) {
            throw ValidationException::withMessages(['subject_ids' => 'Choose at least one subject.']);
        }

        $offer = $this->offerableSubjects($student, $curriculum, $term, $level)->keyBy(fn ($o) => $o['line']->subject_id);
        $problems = [];
        foreach ($subjectIds as $id) {
            if (! $offer->has($id)) {
                $code = Subject::query()->whereKey($id)->value('code') ?? "#{$id}";
                $problems[] = "{$code} is not offered this semester in the student's curriculum (already passed, or no section has a class schedule for it)";
            } elseif ($offer[$id]['unmet'] !== '') {
                $problems[] = "{$offer[$id]['line']->subject->code} needs {$offer[$id]['unmet']}";
            }
        }
        if ($problems) {
            throw ValidationException::withMessages(['subject_ids' => implode('; ', $problems).'.']);
        }

        // Co-requisites: taken together with the chosen subjects, or passed before.
        $chosen = collect($subjectIds)->map(fn ($id) => (int) $id);
        $passed = $this->prerequisites->passedSubjectIds($student);
        foreach ($chosen as $id) {
            if ($offer->has($id) && ($missing = $this->prerequisites->missing($student, $offer[$id]['line'], $passed, $level, $chosen)) !== []) {
                $problems[] = "{$offer[$id]['line']->subject->code} needs ".implode(', ', $missing);
            }
        }
        if ($problems) {
            throw ValidationException::withMessages(['subject_ids' => implode('; ', $problems).'.']);
        }

        // Maximum load: the units of the student's own block for the year level and semester.
        $units = round($offer->only($subjectIds)->sum(fn ($o) => (float) $o['line']->subject->units), 1);
        $max = $this->maxLoad($level, $term, $curriculum);
        if ($max !== null && $units > $max) {
            throw ValidationException::withMessages(['subject_ids' => sprintf(
                'The load is %s units, over the maximum of %s units for %s, %s. Remove subjects; an overload is approved afterwards on Override student load.',
                rtrim(rtrim(number_format($units, 1), '0'), '.'), rtrim(rtrim(number_format($max, 1), '0'), '.'), $level->name, $term->type->getLabel(),
            )]);
        }

        // Chosen sections: each must schedule its subject this semester, and the chosen classes may not clash.
        $classes = app(ChangeOfSubjectsService::class);
        $sections = collect($subjectIds)->mapWithKeys(fn ($id) => [$id => (int) ($subjectSections[$id] ?? 0) ?: null])->filter();
        foreach ($sections as $id => $sectionId) {
            if (! $classes->sectionChoices($term->id, $id, $curriculum)->contains(fn ($c) => $c['section']->id === $sectionId)) {
                $problems[] = "{$offer[$id]['line']->subject->code} has no class schedule in the chosen section";
            } elseif ($clash = $classes->clashesWith($term->id, $sections->all(), $id, $sectionId)) {
                $problems[] = "{$offer[$id]['line']->subject->code} clashes with ".implode(', ', $clash);
            }
        }
        if ($problems) {
            throw ValidationException::withMessages(['subject_ids' => implode('; ', array_unique($problems)).'.']);
        }

        return DB::transaction(function () use ($student, $term, $level, $program, $section, $curriculum, $subjectIds, $offer, $sections, $classes) {
            if ($section) {
                Section::query()->whereKey($section->id)->lockForUpdate()->first();
                if ($section->enrolledCount($term) >= $section->capacity) {
                    throw ValidationException::withMessages(['section_id' => "Section {$section->name} is full ({$section->capacity} students)."]);
                }
            }

            // First enrollment: a temporary student gets the official student number.
            app(StudentService::class)->makeOfficial($student);

            $enrollment = Enrollment::query()->create([
                'student_id' => $student->id,
                'term_id' => $term->id,
                'grade_level_id' => $level->id,
                'program_id' => $program?->id,
                'curriculum_id' => $curriculum->id,
                'section_id' => $section?->id,
                'load_type' => LoadType::Irregular,
                'status' => EnrollmentStatus::Enrolled,
                'enrolled_at' => now(),
            ]);
            app(EnrollmentClearanceService::class)->link($enrollment);

            foreach ($subjectIds as $id) {
                $enrollment->subjects()->create(['subject_id' => $id, 'term' => $offer[$id]['line']->term, 'section_id' => $sections[$id] ?? null]);
                if (isset($sections[$id])) {
                    // Lock the section so two registrars can't take its last seat in the class together.
                    $chosen = Section::query()->whereKey($sections[$id])->lockForUpdate()->first();
                    if ($chosen->capacity && $classes->classSize($term->id, $chosen->id, $id) > $chosen->capacity) {
                        throw ValidationException::withMessages(['subject_ids' => "{$offer[$id]['line']->subject->code} in {$chosen->name} is full ({$chosen->capacity} students). Choose another section."]);
                    }
                }
            }
            // Non-block subjects come from several sections: record the section each one is taken in.
            app(ChangeOfSubjectsService::class)->assignSections($enrollment);

            $this->skipped = [];
            $this->unscheduled = [];

            if ((int) $student->program_id !== $program->id || (int) $student->curriculum_id !== $curriculum->id) {
                $student->update(['program_id' => $program->id, 'curriculum_id' => $curriculum->id]);
            }
            $this->syncStanding($student, $level);

            return $enrollment;
        });
    }

    /** @throws ValidationException */
    private function resolveCurriculum(Student $student, GradeLevel $level, ?Program $program, ?Curriculum $curriculum): ?Curriculum
    {
        if (! $level->department->requiresProgram()) {
            return $this->resolveGradeSchoolCurriculum($student, $level, $curriculum);
        }

        $curriculum ??= ((int) $student->program_id === $program->id && $student->curriculum_id)
            ? $student->curriculum
            : Curriculum::latestFor($program);

        if (! $curriculum) {
            throw ValidationException::withMessages(['curriculum_id' => "{$program->code} has no curriculum yet. Add one under Registrar setup → Curricula."]);
        }

        if ((int) $curriculum->program_id !== $program->id) {
            throw ValidationException::withMessages(['curriculum_id' => "{$curriculum->name} is not a {$program->code} curriculum."]);
        }

        return $curriculum;
    }

    /**
     * Pre-Nursery to Grade 10: the curriculum given, the student's own one for the department, or the department's
     * newest open one. Null (the grade level's list on Grade/Year levels) when there is none, or when it has no
     * subjects for the grade level.
     *
     * @throws ValidationException
     */
    private function resolveGradeSchoolCurriculum(Student $student, GradeLevel $level, ?Curriculum $curriculum): ?Curriculum
    {
        if ($curriculum && ($curriculum->department !== $level->department || ! $curriculum->isForGradeSchool())) {
            throw ValidationException::withMessages(['curriculum_id' => "{$curriculum->name} is not a {$level->department->getLabel()} curriculum."]);
        }

        $own = $student->curriculum;
        $curriculum ??= ($own && $own->isForGradeSchool() && $own->department === $level->department)
            ? $own
            : Curriculum::latestForDepartment($level->department);

        return $curriculum && $curriculum->subjects()->where('grade_level_id', $level->id)->exists() ? $curriculum : null;
    }

    /**
     * Add a subject to an enrollment. If the student's curriculum lists prerequisites the student
     * hasn't passed, a reason for overriding them is required (kept on the record and audited).
     *
     * @throws ValidationException
     */
    public function addSubject(Enrollment $enrollment, Subject $subject, ?string $overrideReason = null, SubjectTerm|int|null $term = null): void
    {
        $term = $term instanceof SubjectTerm ? $term : SubjectTerm::tryFrom((int) $term);
        // Default term: as placed in the student's curriculum (college 1st/2nd semester only).
        if (SubjectTerm::appliesTo($enrollment->gradeLevel->department, $enrollment->term->type)) {
            $term ??= $this->prerequisites->curriculumLine($enrollment->curriculum, $subject)?->term;
        } else {
            $term = null;
        }

        if ($enrollment->subjects()->where('subject_id', $subject->id)->exists()) {
            throw ValidationException::withMessages(['subject_id' => "{$subject->code} is already in this enrollment."]);
        }

        $missing = $this->prerequisites->missingForEnrollment($enrollment, $subject);
        $overrideReason = blank($overrideReason) ? null : trim($overrideReason);

        if ($missing !== [] && ! $overrideReason) {
            throw ValidationException::withMessages([
                'prerequisite_override' => "{$subject->code} requires ".implode(', ', $missing).', not yet met. Give a reason to override.',
            ]);
        }

        $enrollment->subjects()->create([
            'subject_id' => $subject->id,
            'term' => $term,
            'prerequisite_override' => $missing !== [] ? $overrideReason : null,
        ]);
    }

    /** Move a subject on the load to the 1st or 2nd Term (null = whole semester). Audited. */
    public function setTerm(EnrollmentSubject $line, ?SubjectTerm $term): EnrollmentSubject
    {
        if ($term && ! SubjectTerm::appliesTo($line->enrollment->gradeLevel->department, $line->enrollment->term->type)) {
            throw ValidationException::withMessages(['term' => 'Terms apply to college 1st and 2nd semester subjects only.']);
        }

        $line->update(['term' => $term]);

        return $line;
    }

    /**
     * Replace an elective slot on the load (e.g. "GE Elective 1") with one of its options.
     *
     * @throws ValidationException
     */
    public function chooseElective(EnrollmentSubject $line, Subject $option): EnrollmentSubject
    {
        $slot = $line->enrollment->curriculum?->subjects()->with('options')->where('subject_id', $line->subject_id)->first();

        if (! $slot || ! $slot->options->contains($option)) {
            throw ValidationException::withMessages(['subject_id' => "{$option->code} is not an option of {$line->subject->code}."]);
        }
        if ($line->grades()->exists()) {
            throw ValidationException::withMessages(['subject_id' => 'Grades were already encoded for this subject.']);
        }
        if ($line->enrollment->subjects()->where('subject_id', $option->id)->exists()) {
            throw ValidationException::withMessages(['subject_id' => "{$option->code} is already in this enrollment."]);
        }

        $line->update(['subject_id' => $option->id]); // audited

        return $line;
    }

    /** @return array<string, string> subject code => unmet prerequisite codes */
    public function skippedSubjects(): array
    {
        return $this->skipped;
    }

    /** @return array<int, string> codes of block subjects left out because no class schedule offers them */
    public function unscheduledSubjects(): array
    {
        return $this->unscheduled;
    }

    /** Dropped subjects stay on record with a DRP remark; they are not deleted. */
    public function dropSubject(Enrollment $enrollment, Subject $subject): void
    {
        $enrollment->subjects()->where('subject_id', $subject->id)->firstOrFail()
            ->update(['remark' => SubjectRemark::Dropped]);
    }

    public function withdraw(Enrollment $enrollment, ?string $reason = null): Enrollment
    {
        $enrollment->update(['status' => EnrollmentStatus::Withdrawn, 'remarks' => $reason]);

        return $enrollment;
    }

    private function validate(Student $student, Term $term, GradeLevel $level, ?Program $program, ?Section $section): void
    {
        $errors = [];
        $department = $level->department;

        if ($student->status !== StudentStatus::Active) {
            $errors['student_id'] = "Only active students can be enrolled (student is {$student->status->getLabel()}).";
        }

        if (Enrollment::withTrashed()->where('student_id', $student->id)->where('term_id', $term->id)->exists()) {
            $errors['student_id'] = "Student is already enrolled for {$term->name}.";
        } elseif ($problem = app(EnrollmentClearanceService::class)->problem($student, $term)) {
            // Downpayment or promissory note first (Fees & Assessment).
            $errors['student_id'] = $problem;
        }

        if (! $department->acceptsTerm($term->type)) {
            $errors['term_id'] = $department->enrollsPerSemester()
                ? "{$department->getLabel()} enrolls per semester; choose a semester or summer term."
                : "{$department->getLabel()} enrolls for the full school year; choose the Full year term.";
        }

        if ($department->requiresProgram() && ! $program) {
            $errors['program_id'] = $department === Department::SeniorHigh
                ? 'Choose a strand.' : 'Choose a program.';
        }

        if ($program && $program->department !== $department) {
            $errors['program_id'] = "{$program->code} is not a {$department->getLabel()} program.";
        }

        if ($section && ($section->school_year_id !== $term->school_year_id || $section->grade_level_id !== $level->id)) {
            $errors['section_id'] = 'Section does not belong to this school year and grade level.';
        }

        if ($section && $section->program_id && $section->program_id !== $program?->id) {
            $errors['section_id'] = 'Section belongs to a different program.';
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }
}
