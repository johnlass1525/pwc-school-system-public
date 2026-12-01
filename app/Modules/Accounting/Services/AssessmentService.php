<?php

namespace App\Modules\Accounting\Services;

use App\Models\User;
use App\Modules\Accounting\Enums\FeeBasis;
use App\Modules\Accounting\Enums\FeeCategory;
use App\Modules\Accounting\Models\Assessment;
use App\Modules\Accounting\Models\Fee;
use App\Modules\Accounting\Models\FeeExcludedSubject;
use App\Modules\Accounting\Models\PaymentScheme;
use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Registrar\Services\ChangeOfSubjectsService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Assessment of an enrollment: which fees apply, the tuition units, the payment scheme discount and
 * the installments. See docs/modules/accounting.md (Rules).
 */
class AssessmentService
{
    public function __construct(private ChangeOfSubjectsService $subjects) {}

    /**
     * Active fees of the enrollment's school year that match its department, program and grade level.
     * For the same category + name (+ subject) only the most specific fee is kept.
     *
     * @return Collection<int, Fee>
     */
    public function applicableFees(Enrollment $enrollment): Collection
    {
        $enrollment->loadMissing(['term', 'gradeLevel']);
        $department = $enrollment->gradeLevel?->department;

        return Fee::query()
            ->with(['subject', 'program', 'gradeLevel'])
            ->where('school_year_id', $enrollment->term->school_year_id)
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('department')->orWhere('department', $department?->value))
            ->where(fn ($q) => $q->whereNull('program_id')->orWhere('program_id', $enrollment->program_id))
            ->where(fn ($q) => $q->whereNull('grade_level_id')->orWhere('grade_level_id', $enrollment->grade_level_id))
            ->get()
            ->groupBy(fn (Fee $fee) => $fee->category->value.'|'.mb_strtolower(trim($fee->name)).'|'.$fee->subject_id)
            ->map(fn (Collection $same) => $same->sortByDesc(fn (Fee $fee) => self::specificity($fee))->first())
            ->sortBy(fn (Fee $fee) => [array_search($fee->category, FeeCategory::cases(), true), $fee->basis === FeeBasis::PerSubject ? 1 : 0, mb_strtolower($fee->name)])
            ->values();
    }

    private static function specificity(Fee $fee): int
    {
        return ($fee->program_id ? 4 : 0) + ($fee->grade_level_id ? 2 : 0) + ($fee->department ? 1 : 0);
    }

    /** @return Collection<int, EnrollmentSubject> subjects carried (dropped / withdrawn left out) */
    public function carriedSubjects(Enrollment $enrollment): Collection
    {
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
            ->sum(fn (EnrollmentSubject $s) => (float) $s->subject->units);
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
    public function compute(Enrollment $enrollment, ?PaymentScheme $scheme = null): array
    {
        $carried = $this->carriedSubjects($enrollment);
        $units = $this->tuitionUnits($enrollment, $carried);
        $carriedIds = $carried->pluck('subject_id')->all();
        $lines = [];

        foreach ($this->applicableFees($enrollment) as $fee) {
            [$quantity, $description] = match ($fee->basis) {
                FeeBasis::PerUnit => [$units, "{$fee->name} ({$this->units($units)} units × ".number_format((float) $fee->amount, 2).')'],
                FeeBasis::Fixed => [1.0, $fee->name],
                FeeBasis::PerSubject => [in_array($fee->subject_id, $carriedIds, true) ? 1.0 : 0.0, $fee->name.($fee->subject ? " ({$fee->subject->code})" : '')],
            };
            if ($quantity <= 0) {
                continue;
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
    public function assess(Enrollment $enrollment, ?PaymentScheme $scheme, ?User $by = null): Assessment
    {
        if ($scheme && $scheme->school_year_id !== $enrollment->term->school_year_id) {
            throw ValidationException::withMessages(['payment_scheme_id' => 'This payment scheme belongs to another school year.']);
        }

        $result = $this->compute($enrollment, $scheme);
        if ($result['lines'] === []) {
            throw ValidationException::withMessages(['payment_scheme_id' => 'No fees apply to this enrollment. Set up the fees of '.$enrollment->term->schoolYear->name.' in Fee maintenance first.']);
        }

        return DB::transaction(function () use ($enrollment, $scheme, $by, $result) {
            $assessment = Assessment::query()->firstOrNew(['enrollment_id' => $enrollment->id]);
            $assessment->fill([
                'payment_scheme_id' => $scheme?->id,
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
