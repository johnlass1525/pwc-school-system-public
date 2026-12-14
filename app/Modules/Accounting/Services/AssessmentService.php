<?php

namespace App\Modules\Accounting\Services;

use App\Models\User;
use App\Modules\Accounting\Enums\FeeBasis;
use App\Modules\Accounting\Enums\FeeCategory;
use App\Modules\Accounting\Enums\FeeChargeTo;
use App\Modules\Accounting\Models\Assessment;
use App\Modules\Accounting\Models\AssessmentLine;
use App\Modules\Accounting\Models\Fee;
use App\Modules\Accounting\Models\FeeExcludedSubject;
use App\Modules\Accounting\Models\PaymentScheme;
use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Registrar\Models\GradeLevel;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Models\Term;
use App\Modules\Registrar\Services\ChangeOfSubjectsService;
use App\Modules\Students\Enums\EntryStatus;
use App\Modules\Students\Models\Student;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Assessment of an enrollment: which fees apply, the tuition units, the payment scheme discount and
 * the installments. See docs/modules/accounting.md (Rules).
 */
class AssessmentService
{
    /** Set while estimate() runs: the subjects taken and whether the student is an old student (no saved enrollment). */
    private ?Collection $estimateSubjects = null;

    private bool $estimateOld = false;

    public function __construct(private ChangeOfSubjectsService $subjects) {}

    /**
     * Estimated assessment for an applicant or student (Admission > Courses Fees), not saved: the fees of the term's
     * school year that apply to the course, year level and semester, for the subjects given, new or old student,
     * by the same rules as compute(). Per subject: its tuition (units × the per-unit tuition rates) and hands-on fees.
     *
     * @param  Collection<int, Subject>  $subjects
     * @return array{units: float, gross: float, tuition_total: float, rate: float, lines: array<int, array<string, mixed>>, subjects: array<int, array{tuition: float, hands_on: float}>}
     */
    public function estimate(Term $term, ?Program $program, GradeLevel $level, Collection $subjects, bool $oldStudent): array
    {
        $enrollment = new Enrollment(['term_id' => $term->id, 'program_id' => $program?->id, 'grade_level_id' => $level->id]);
        $enrollment->setRelation('term', $term)->setRelation('gradeLevel', $level)->setRelation('program', $program)
            ->setRelation('student', new Student(['entry_status' => EntryStatus::New]));
        $carried = $subjects->map(fn (Subject $subject) => (new EnrollmentSubject)->setRelation('subject', $subject))->values();

        $this->estimateSubjects = $carried;
        $this->estimateOld = $oldStudent;
        try {
            $result = $this->compute($enrollment, null, []);
            $fees = $this->applicableFees($enrollment);
        } finally {
            $this->estimateSubjects = null;
            $this->estimateOld = false;
        }

        $rate = (float) $fees->filter(fn (Fee $fee) => $fee->basis === FeeBasis::PerUnit && $fee->isTuition() && ! $fee->is_optional)->sum('amount');
        $excluded = FeeExcludedSubject::query()->where('school_year_id', $term->school_year_id)->pluck('subject_id')->all();
        $handsOn = $fees->filter(fn (Fee $fee) => $fee->basis === FeeBasis::PerSubject && ! $fee->is_optional);
        $perSubject = [];
        foreach ($subjects as $subject) {
            $perSubject[$subject->id] = [
                'tuition' => in_array($subject->id, $excluded, true) ? 0.0 : round((float) $subject->units * $rate, 2),
                'hands_on' => round((float) $handsOn->filter(fn (Fee $fee) => $fee->coversSubject($subject))->sum('amount'), 2),
            ];
        }

        return [
            'units' => $result['units'],
            'gross' => $result['gross'],
            'tuition_total' => $result['tuition_total'],
            'rate' => $rate,
            'lines' => $result['lines'],
            'subjects' => $perSubject,
        ];
    }

    /**
     * Active fees of the enrollment's school year that match its department, course / strand, grade level,
     * semester and student (new / old / returnee, foreign). A course that has fees of its own in a category
     * uses only its own list for that category; otherwise the "all courses" fees apply. For the same
     * category + name (+ subject) only the most specific fee is kept. Optional fees are included here;
     * compute() charges only the ones chosen.
     *
     * @return Collection<int, Fee>
     */
    public function applicableFees(Enrollment $enrollment): Collection
    {
        $enrollment->loadMissing(['term', 'gradeLevel', 'student']);
        $department = $enrollment->gradeLevel?->department;
        $yearId = $enrollment->term->school_year_id;
        $foreign = (bool) $enrollment->student?->isForeign();

        $ownCategories = $enrollment->program_id ? Fee::query()
            ->where('school_year_id', $yearId)->where('is_active', true)->where('program_id', $enrollment->program_id)
            ->get(['category'])->map(fn (Fee $fee) => $fee->category->value)->unique()->all() : [];

        return Fee::query()
            ->with(['subject', 'program', 'gradeLevel'])
            ->where('school_year_id', $yearId)
            ->where('is_active', true)
            // Paid at the cashier when needed (Other School Fees page), never assessed.
            ->where('pay_at_cashier', false)
            ->where(fn ($q) => $q->whereNull('department')->orWhere('department', $department?->value))
            ->where(fn ($q) => $q->whereNull('program_id')->orWhere('program_id', $enrollment->program_id))
            ->where(fn ($q) => $q->whereNull('grade_level_id')->orWhere('grade_level_id', $enrollment->grade_level_id))
            ->where(fn ($q) => $q->whereNull('term_type')->orWhere('term_type', $enrollment->term->type?->value))
            ->get()
            ->reject(fn (Fee $fee) => $fee->program_id === null && in_array($fee->category->value, $ownCategories, true))
            ->filter(fn (Fee $fee) => (! $fee->charge_to || $this->chargedTo($enrollment, $fee->charge_to)) && (! $fee->foreign_only || $foreign))
            ->groupBy(fn (Fee $fee) => $fee->category->value.'|'.mb_strtolower(trim($fee->name)).'|'.$fee->subject_id.'|'.Fee::categoryKey($fee->subject_category))
            ->map(fn (Collection $same) => $same->sortByDesc(fn (Fee $fee) => self::specificity($fee))->first())
            ->sortBy(fn (Fee $fee) => [array_search($fee->category, FeeCategory::cases(), true), $fee->basis === FeeBasis::PerSubject ? 1 : 0, mb_strtolower($fee->name)])
            ->values();
    }

    /** Optional fees that may be added to this enrollment's assessment. @return Collection<int, Fee> */
    public function optionalFees(Enrollment $enrollment): Collection
    {
        return $this->applicableFees($enrollment)->filter(fn (Fee $fee) => $fee->is_optional)->values();
    }

    /** Enrolled here in an earlier term (old student). */
    public function isOldStudent(Enrollment $enrollment): bool
    {
        if ($this->estimateSubjects !== null) {
            return $this->estimateOld;
        }

        return Enrollment::query()->where('student_id', $enrollment->student_id)->where('term_id', '<', $enrollment->term_id)->exists();
    }

    /** Does the student fall under "only new enrollees / old students / returnees"? */
    public function chargedTo(Enrollment $enrollment, FeeChargeTo $to): bool
    {
        $returnee = $enrollment->student?->entry_status === EntryStatus::Returnee;

        return match ($to) {
            FeeChargeTo::New => ! $returnee && ! $this->isOldStudent($enrollment),
            FeeChargeTo::Old => $this->isOldStudent($enrollment),
            FeeChargeTo::Returnee => $returnee,
            FeeChargeTo::PublicSchool => (bool) $enrollment->student?->public_school,
            FeeChargeTo::NotPublicSchool => ! $enrollment->student?->public_school,
        };
    }

    /**
     * Names of fees already assessed on the student's earlier enrollments of the same school year
     * (for fees charged once a year).
     *
     * @return array<int, string>
     */
    private function chargedEarlierThisYear(Enrollment $enrollment): array
    {
        return AssessmentLine::query()
            ->with('fee')
            ->whereHas('assessment.enrollment', fn ($q) => $q->where('student_id', $enrollment->student_id)
                ->where('term_id', '<', $enrollment->term_id)
                ->whereHas('term', fn ($t) => $t->where('school_year_id', $enrollment->term->school_year_id)))
            ->get()
            ->map(fn (AssessmentLine $line) => mb_strtolower(trim((string) $line->fee?->name)))
            ->filter()->unique()->values()->all();
    }

    private static function specificity(Fee $fee): int
    {
        // A fee only for some students (e.g. the "(Public)" tuition) wins over the same fee for everyone.
        return ($fee->charge_to ? 8 : 0) + ($fee->program_id ? 4 : 0) + ($fee->grade_level_id ? 2 : 0) + ($fee->department ? 1 : 0);
    }

    /** @return Collection<int, EnrollmentSubject> subjects carried (dropped / withdrawn left out) */
    public function carriedSubjects(Enrollment $enrollment): Collection
    {
        if ($this->estimateSubjects !== null) {
            return $this->estimateSubjects;
        }

        return $this->subjects->active($enrollment);
    }

    /**
     * Carried subjects with schedule and section / room, as on the Certification of Registration:
     * "MW 1:00PM-4:00PM" and "BSIT 1-A/MG 401". Schedules come from the subject's own section, else the
     * enrollment's (Class programs).
     *
     * @return Collection<int, array{line: EnrollmentSubject, schedule: string, section: string}>
     */
    public function subjectRows(Enrollment $enrollment): Collection
    {
        $enrollment->loadMissing('section');

        return $this->carriedSubjects($enrollment)->map(function (EnrollmentSubject $s) use ($enrollment) {
            $sectionId = $s->effectiveSectionId();
            $meetings = $this->subjects->schedules($enrollment, $s->subject_id, $sectionId);
            $section = $s->section ?? $enrollment->section;
            $time = fn ($m) => str_replace(' ', '', ClassSchedule::formatTime($m->time_from).'-'.ClassSchedule::formatTime($m->time_to));

            return [
                'line' => $s,
                'schedule' => $meetings->map(fn ($m) => str_replace('-', '', ClassSchedule::formatDays($m->days ?? [])).' '.$time($m))->implode(', ')
                    ?: ($sectionId ? 'TBA' : 'No section'),
                'section' => $section
                    ? $section->name.'/'.($meetings->first()?->room?->code ?? 'TBA').($s->term ? '-'.$s->term->getLabel() : '')
                    : '-',
            ];
        });
    }

    /** Units charged tuition: carried subjects minus the excluded subjects of the school year. */
    public function tuitionUnits(Enrollment $enrollment, ?Collection $carried = null): float
    {
        $carried ??= $this->carriedSubjects($enrollment);
        $excluded = FeeExcludedSubject::query()
            ->where('school_year_id', $enrollment->term->school_year_id)
            ->pluck('subject_id')->all();

        return (float) $carried->reject(fn (EnrollmentSubject $s) => in_array($s->subject_id, $excluded, true))
            ->sum(fn (EnrollmentSubject $s) => $s->unitsEnrolled()); // Lec / Lab only counts that part
    }

    /** @return Collection<int, PaymentScheme> */
    public function schemes(Enrollment $enrollment): Collection
    {
        return PaymentScheme::query()
            ->where('school_year_id', $enrollment->term->school_year_id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
    }

    /**
     * Work out the assessment without saving it.
     *
     * @return array{units: float, lines: array<int, array<string, mixed>>, gross: float, tuition_total: float, discount: float, net: float, installments: array<int, array<string, mixed>>}
     */
    public function compute(Enrollment $enrollment, ?PaymentScheme $scheme = null, ?array $optionalFeeIds = null): array
    {
        $carried = $this->carriedSubjects($enrollment);
        $units = $this->tuitionUnits($enrollment, $carried);
        $optionalFeeIds = array_map('intval', $optionalFeeIds
            ?? Assessment::query()->where('enrollment_id', $enrollment->id)->first()?->optional_fee_ids
            ?? []);
        $fees = $this->applicableFees($enrollment);
        $earlier = $this->estimateSubjects === null && $fees->contains(fn (Fee $fee) => $fee->yearly) ? $this->chargedEarlierThisYear($enrollment) : [];
        $once = [];
        $lines = [];

        foreach ($fees as $fee) {
            $name = mb_strtolower(trim($fee->name));
            if (($fee->is_optional && ! in_array($fee->id, $optionalFeeIds, true))
                || ($fee->yearly && in_array($name, $earlier, true))) {
                continue;
            }

            // Hands-on fees: once for each carried subject of its subject / subject category.
            $handsOn = $fee->basis === FeeBasis::PerSubject
                ? $carried->filter(fn (EnrollmentSubject $s) => $fee->coversSubject($s->subject))->map(fn (EnrollmentSubject $s) => $s->subject->code)->values()
                : collect();
            [$quantity, $description] = match ($fee->basis) {
                FeeBasis::PerUnit => [$units, "{$fee->name} ({$this->units($units)} units × ".number_format((float) $fee->amount, 2).')'],
                FeeBasis::Fixed => [1.0, $fee->name],
                FeeBasis::PerSubject => [(float) $handsOn->count(), $fee->name.($handsOn->isNotEmpty() ? ' ('.$handsOn->implode(', ').')' : '')],
            };
            if ($quantity <= 0) {
                continue;
            }

            // Charged only once even when several of its subjects are taken (e.g. laboratory deposit).
            if ($fee->charged_once) {
                if (isset($once[$name])) {
                    continue;
                }
                $once[$name] = true;
                $quantity = 1.0;
                $description = $fee->name;
            }

            $lines[] = [
                'fee_id' => $fee->id,
                'category' => $fee->category,
                'description' => $description,
                'quantity' => $quantity,
                'rate' => (float) $fee->amount,
                'amount' => round($quantity * (float) $fee->amount, 2),
                'counts_as_tuition' => $fee->isTuition(),
            ];
        }

        $gross = round(array_sum(array_column($lines, 'amount')), 2);
        $tuition = round(array_sum(array_map(fn ($l) => $l['counts_as_tuition'] ? $l['amount'] : 0, $lines)), 2);
        $discount = $scheme ? round($tuition * (float) $scheme->tuition_discount_percent / 100, 2) : 0.0;
        $net = round($gross - $discount, 2);

        return [
            'units' => $units,
            'lines' => $lines,
            'gross' => $gross,
            'tuition_total' => $tuition,
            'discount' => $discount,
            'net' => $net,
            'installments' => $this->installments($scheme, $net),
        ];
    }

    /**
     * The scheme's downpayment first, then the rest split by the installment percents
     * (the last installment takes the rounding).
     *
     * @return array<int, array{sequence: int, label: string, due_on: ?string, amount: float}>
     */
    public function installments(?PaymentScheme $scheme, float $net): array
    {
        $rows = [];
        $downpayment = round(min($net, (float) ($scheme?->downpayment ?? 0)), 2);
        if ($downpayment > 0) {
            $rows[] = ['sequence' => 1, 'label' => 'Downpayment', 'due_on' => null, 'amount' => $downpayment];
        }

        $rest = round($net - $downpayment, 2);
        foreach ($this->split($scheme?->installments ?: [['label' => 'Full payment', 'due_on' => null, 'percent' => 100]], $rest) as $row) {
            $rows[] = ['sequence' => count($rows) + 1, ...$row];
        }

        return $rows;
    }

    /**
     * Split an amount over installment steps by their percents; the last takes the rounding.
     *
     * @param  array<int, array<string, mixed>>  $steps
     * @return array<int, array{label: string, due_on: ?string, amount: float}>
     */
    public function split(array $steps, float $amount): array
    {
        $steps = array_values($steps);
        $totalPercent = array_sum(array_map(fn ($s) => (float) ($s['percent'] ?? 0), $steps)) ?: 100;
        $rows = [];
        $left = $amount;

        foreach ($steps as $i => $step) {
            $value = $i === count($steps) - 1 ? round($left, 2) : round($amount * (float) ($step['percent'] ?? 0) / $totalPercent, 2);
            $left = round($left - $value, 2);
            $rows[] = ['label' => $step['label'], 'due_on' => $step['due_on'] ?? null, 'amount' => $value];
        }

        return $rows;
    }

    /**
     * Installments still to pay, as on the Certification of Registration: the balance due spread over the
     * scheme's installments by their percents (it changes with actual payments and adjustments).
     *
     * @return array<int, array{label: string, due_on: ?string, amount: float}>
     */
    public function remainingSchedule(?PaymentScheme $scheme, float $balance): array
    {
        if ($balance <= 0) {
            return [];
        }

        return $this->split($scheme?->installments ?: [['label' => 'Balance', 'due_on' => null, 'percent' => 100]], $balance);
    }

    /** Save (or redo) the assessment. Payments and adjustments are kept. */
    public function assess(Enrollment $enrollment, ?PaymentScheme $scheme, ?User $by = null, ?array $optionalFeeIds = null): Assessment
    {
        $optionalFeeIds ??= Assessment::query()->where('enrollment_id', $enrollment->id)->first()?->optional_fee_ids ?? [];
        $optionalFeeIds = array_values(array_intersect(array_map('intval', $optionalFeeIds), $this->optionalFees($enrollment)->pluck('id')->all()));

        if ($scheme && $scheme->school_year_id !== $enrollment->term->school_year_id) {
            throw ValidationException::withMessages(['payment_scheme_id' => 'This payment scheme belongs to another school year.']);
        }

        $result = $this->compute($enrollment, $scheme, $optionalFeeIds);
        if ($result['lines'] === []) {
            throw ValidationException::withMessages(['payment_scheme_id' => 'No fees apply to this enrollment. Set up the fees of '.$enrollment->term->schoolYear->name.' in Fee maintenance first.']);
        }

        return DB::transaction(function () use ($enrollment, $scheme, $by, $result, $optionalFeeIds) {
            $assessment = Assessment::query()->firstOrNew(['enrollment_id' => $enrollment->id]);
            $assessment->fill([
                'payment_scheme_id' => $scheme?->id,
                'optional_fee_ids' => $optionalFeeIds,
                'tuition_units' => $result['units'],
                'gross' => $result['gross'],
                'tuition_total' => $result['tuition_total'],
                'discount' => $result['discount'],
                'net' => $result['net'],
                'assessed_by' => ($by ?? auth()->user())?->id,
                'assessed_at' => now(),
            ])->save();

            $assessment->lines()->delete();
            $assessment->lines()->createMany($result['lines']);
            $assessment->installments()->delete();
            $assessment->installments()->createMany($result['installments']);

            return $assessment->load(['lines', 'installments', 'scheme']);
        });
    }

    private function units(float $units): string
    {
        return rtrim(rtrim(number_format($units, 1), '0'), '.');
    }
}
