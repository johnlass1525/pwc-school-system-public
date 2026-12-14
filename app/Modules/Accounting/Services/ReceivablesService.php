<?php

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Enums\LineKind;
use App\Modules\Accounting\Enums\PaymentStatus;
use App\Modules\Accounting\Enums\PromissoryStatus;
use App\Modules\Accounting\Models\Assessment;
use App\Modules\Accounting\Models\FeeAdjustment;
use App\Modules\Accounting\Models\PaymentLine;
use App\Modules\Accounting\Models\PromissoryNote;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\GradeLevel;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\Section;
use App\Modules\Registrar\Models\Term;
use App\Modules\Students\Models\Student;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Receivables reports: every term account (enrollment) with its assessment, discounts, added charges, payments and
 * balance, computed in bulk with the same rules as LedgerService::account, and the unpaid installments aged by due
 * date (InstallmentService::schedule). Used by Receivables Summary, Students with Balances, Statements of Account
 * and Promissory Note Monitoring.
 */
class ReceivablesService
{
    /** Aging buckets of unpaid installments, by days past the due date. */
    public const BUCKETS = [
        'not_due' => 'Not yet due',
        'd0_30' => '0-30 days',
        'd31_60' => '31-60 days',
        'd61_90' => '61-90 days',
        'over_90' => 'Over 90 days',
    ];

    /** Ways to group the Receivables Summary. */
    public const GROUPS = ['department' => 'Department', 'program' => 'Course', 'grade_level' => 'Year / grade level', 'section' => 'Section'];

    /** Orders of Students with Balances. */
    public const SORTS = ['name' => 'Name', 'balance' => 'Highest balance', 'overdue' => 'Most overdue'];

    /** Promissory note situations (Promissory Note Monitoring). */
    public const NOTE_STATUSES = ['Overdue', 'Due this week', 'Not yet due', 'Kept'];

    public function __construct(private InstallmentService $installments) {}

    /**
     * Report filters from a page's form state or a printout's query string.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, int|string|bool>
     */
    public static function filtersFrom(array $input): array
    {
        $int = fn (string $key) => filled($input[$key] ?? null) && (int) $input[$key] > 0 ? (int) $input[$key] : null;
        $bool = fn (string $key) => filter_var($input[$key] ?? false, FILTER_VALIDATE_BOOLEAN) ?: null;
        $pick = fn (string $key, array $allowed) => in_array($input[$key] ?? null, $allowed, true) ? $input[$key] : null;

        return array_filter([
            'term_id' => $int('term_id'),
            'department' => Department::tryFrom((string) ($input['department'] ?? ''))?->value,
            'program_id' => $int('program_id'),
            'grade_level_id' => $int('grade_level_id'),
            'section_id' => $int('section_id'),
            'student_id' => $int('student_id'),
            'group_by' => $pick('group_by', array_keys(self::GROUPS)),
            'sort' => $pick('sort', array_keys(self::SORTS)),
            'note_status' => $pick('note_status', self::NOTE_STATUSES),
            'all_terms' => $bool('all_terms'),
            'overdue_only' => $bool('overdue_only'),
            'with_balance' => $bool('with_balance'),
        ], fn ($value) => $value !== null);
    }

    /** "2026-2027 1st Semester · College · BSIT · 1st Year College · BSIT 1-A" for report headings. */
    public static function describe(array $filters): string
    {
        $term = ($filters['all_terms'] ?? false) ? null : (isset($filters['term_id']) ? Term::query()->with('schoolYear')->find($filters['term_id']) : null);

        return collect([
            ($filters['all_terms'] ?? false) ? 'All semesters' : ($term ? $term->schoolYear->name.' '.$term->type->getLabel() : 'All semesters'),
            isset($filters['department']) ? Department::from($filters['department'])->getLabel() : null,
            isset($filters['program_id']) ? Program::query()->whereKey($filters['program_id'])->value('code') : null,
            isset($filters['grade_level_id']) ? GradeLevel::query()->whereKey($filters['grade_level_id'])->value('name') : null,
            isset($filters['section_id']) ? Section::query()->whereKey($filters['section_id'])->value('name') : null,
        ])->filter()->implode(' · ');
    }

    /** @return array<string, mixed> Receivables Summary data (page and printout) */
    public static function summaryReport(array $filters): array
    {
        $self = app(self::class);
        $groupBy = $filters['group_by'] ?? 'department';

        return [
            ...$self->summary($self->accounts($filters), $groupBy),
            'groupLabel' => self::GROUPS[$groupBy],
            'heading' => self::describe($filters),
            'buckets' => self::BUCKETS,
        ];
    }

    /** @return array<string, mixed> Students with Balances data (page and printout) */
    public static function balancesReport(array $filters): array
    {
        $self = app(self::class);
        $query = [...$filters, 'with_balance' => true];
        if ($filters['all_terms'] ?? false) {
            unset($query['term_id']);
        }
        $rows = $self->accounts($query)
            ->when($filters['overdue_only'] ?? false, fn (Collection $rows) => $rows->filter(fn (array $row) => $row['overdue'] > 0))
            ->when(($filters['sort'] ?? 'name') === 'balance', fn (Collection $rows) => $rows->sortByDesc('balance'))
            ->when(($filters['sort'] ?? 'name') === 'overdue', fn (Collection $rows) => $rows->sortBy(fn (array $row) => [-$row['overdue'], $row['oldest_due']?->timestamp ?? PHP_INT_MAX]))
            ->values();

        return ['accounts' => $rows, 'totals' => $self->totals($rows), 'heading' => self::describe($filters), 'buckets' => self::BUCKETS, 'allTerms' => (bool) ($filters['all_terms'] ?? false)];
    }

    /** @return array<string, mixed> Promissory Note Monitoring data (page and printout) */
    public static function promissoryReport(array $filters): array
    {
        $all = app(self::class)->promissoryNotes($filters['term_id'] ?? null);
        $rows = isset($filters['note_status']) ? $all->where('status', $filters['note_status'])->values() : $all;

        return [
            'notes' => $rows,
            'counts' => collect(self::NOTE_STATUSES)->mapWithKeys(fn (string $s) => [$s => $all->where('status', $s)->count()])->all(),
            'heading' => self::describe(['term_id' => $filters['term_id'] ?? null]).(isset($filters['note_status']) ? ' · '.$filters['note_status'] : ''),
        ];
    }

    /**
     * Student choices "student no. · name": a search, or one student's label.
     *
     * @return array<int, string>
     */
    public static function studentOptions(?string $search, ?int $id = null): array
    {
        return Student::query()
            ->when($id, fn ($q) => $q->whereKey($id))
            ->when(! $id && filled($search), fn ($q) => $q->where(fn ($w) => $w->where('student_no', 'like', "%{$search}%")
                ->orWhere('last_name', 'like', "%{$search}%")->orWhere('first_name', 'like', "%{$search}%")))
            ->orderBy('last_name')->orderBy('first_name')->limit(50)->get()
            ->mapWithKeys(fn (Student $s) => [$s->id => $s->student_no.' · '.$s->full_name])
            ->all();
    }

    /**
     * Term accounts matching the filters: assessed enrollments, and enrollments with payments or adjustments.
     *
     * @param  array{term_id?: ?int, school_year_id?: ?int, department?: ?string, program_id?: ?int, grade_level_id?: ?int, section_id?: ?int, student_id?: ?int, with_balance?: bool}  $filters
     * @return Collection<int, array{enrollment: Enrollment, gross: float, scheme_discount: float, assessed: float, credits: float, charges: float, adjustments: float, receivable: float, paid: float, balance: float, schedule: array<int, array<string, mixed>>, due_now: float, aging: array<string, float>, overdue: float, next_due: ?CarbonInterface, oldest_due: ?CarbonInterface}>
     */
    public function accounts(array $filters = []): Collection
    {
        $enrollments = $this->query($filters)
            ->with(['student', 'term.schoolYear', 'gradeLevel', 'program', 'section', 'assessment.installments'])
            ->get();
        if ($enrollments->isEmpty()) {
            return collect();
        }
        $ids = $enrollments->modelKeys();

        $paid = PaymentLine::query()->whereIn('enrollment_id', $ids)
            ->where('kind', '!=', LineKind::Other->value)
            ->whereHas('payment', fn ($q) => $q->where('status', PaymentStatus::Valid))
            ->groupBy('enrollment_id')->selectRaw('enrollment_id, sum(amount) as total')
            ->pluck('total', 'enrollment_id');
        $adjustments = FeeAdjustment::query()->whereIn('enrollment_id', $ids)->get()->groupBy('enrollment_id');

        $today = today();
        $rows = $enrollments->map(function (Enrollment $enrollment) use ($paid, $adjustments, $today) {
            $assessment = $enrollment->assessment;
            $own = $adjustments->get($enrollment->id, collect());
            $credits = round((float) $own->filter(fn (FeeAdjustment $a) => $a->type->isCredit())->sum('amount'), 2);
            $charges = round((float) $own->reject(fn (FeeAdjustment $a) => $a->type->isCredit())->sum('amount'), 2);
            $assessed = round((float) ($assessment?->net ?? 0), 2);
            $paidTotal = round((float) ($paid[$enrollment->id] ?? 0), 2);
            $account = [
                'enrollment' => $enrollment,
                'assessed' => $assessed,
                'adjustments' => round($charges - $credits, 2),
                'paid' => $paidTotal,
                'balance' => round($assessed + $charges - $credits - $paidTotal, 2),
            ];
            $schedule = $this->installments->schedule($account);
            ['aging' => $aging, 'next_due' => $next, 'oldest_due' => $oldest] = $this->age($schedule['rows'], $assessment, $today);

            return [
                ...$account,
                'gross' => round((float) ($assessment?->gross ?? 0), 2),
                'scheme_discount' => round((float) ($assessment?->discount ?? 0), 2),
                'credits' => $credits,
                'charges' => $charges,
                'receivable' => round($assessed + $charges - $credits, 2),
                'schedule' => $schedule['rows'],
                'due_now' => $account['balance'] > 0 ? $schedule['due_now'] : 0.0,
                'aging' => $aging,
                'overdue' => round(array_sum($aging) - $aging['not_due'], 2),
                'next_due' => $next,
                'oldest_due' => $oldest,
            ];
        });

        if ($filters['with_balance'] ?? false) {
            $rows = $rows->filter(fn (array $row) => $row['balance'] > 0);
        }

        return $rows->sortBy(fn (array $row) => [mb_strtoupper($row['enrollment']->student->last_name ?? ''), mb_strtoupper($row['enrollment']->student->first_name ?? ''), ...$row['enrollment']->term->sortKey()])
            ->values();
    }

    /**
     * Every account of a school year (full-year and semester terms), computed once per request (dashboard widgets).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function schoolYearAccounts(int $schoolYearId): Collection
    {
        $key = "receivables-school-year:{$schoolYearId}";
        if (! request()->attributes->has($key)) {
            request()->attributes->set($key, $this->accounts(['school_year_id' => $schoolYearId]));
        }

        return request()->attributes->get($key);
    }

    /**
     * Receivables Summary: the accounts' totals per department, course, year level or section.
     *
     * @param  Collection<int, array<string, mixed>>  $accounts
     * @return array{groups: Collection<int, array<string, mixed>>, total: array<string, mixed>}
     */
    public function summary(Collection $accounts, string $groupBy): array
    {
        $groups = $accounts->groupBy(fn (array $row) => $this->groupLabel($row['enrollment'], $groupBy))
            ->map(fn (Collection $rows, string $label) => ['label' => $label, ...$this->totals($rows)])
            ->sortBy('label', SORT_NATURAL)
            ->values();

        return ['groups' => $groups, 'total' => ['label' => 'Total', ...$this->totals($accounts)]];
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return array{accounts: int, with_balance: int, gross: float, discounts: float, charges: float, receivable: float, paid: float, balance: float, overpaid: float, overdue: float, collected_percent: ?float, aging: array<string, float>}
     */
    public function totals(Collection $rows): array
    {
        $sum = fn (string $key) => round((float) $rows->sum($key), 2);
        $receivable = $sum('receivable');
        $paid = $sum('paid');

        return [
            'accounts' => $rows->count(),
            'with_balance' => $rows->where('balance', '>', 0)->count(),
            'gross' => $sum('gross'),
            'discounts' => round($sum('scheme_discount') + $sum('credits'), 2),
            'charges' => $sum('charges'),
            'receivable' => $receivable,
            'paid' => $paid,
            'balance' => round((float) $rows->where('balance', '>', 0)->sum('balance'), 2),
            'overpaid' => round(-(float) $rows->where('balance', '<', 0)->sum('balance'), 2),
            'overdue' => $sum('overdue'),
            'collected_percent' => $receivable > 0 ? round(min($paid, $receivable) / $receivable * 100, 1) : null,
            'aging' => collect(array_keys(self::BUCKETS))
                ->mapWithKeys(fn (string $bucket) => [$bucket => round((float) $rows->sum(fn (array $row) => $row['aging'][$bucket]), 2)])
                ->all(),
        ];
    }

    /** Balance of the student's term accounts before the given term ("old accounts" on a statement). */
    public function oldAccounts(Enrollment $enrollment): float
    {
        return round((float) $this->accounts(['student_id' => $enrollment->student_id])
            ->filter(fn (array $row) => $row['enrollment']->term->sortKey() < $enrollment->term->sortKey())
            ->sum('balance'), 2);
    }

    /**
     * Statement of Account of a term account: the account, its installments, its ORs and the earlier terms' balance.
     *
     * @param  array<string, mixed>  $account  a row of accounts()
     * @return array<string, mixed>
     */
    public function statement(array $account): array
    {
        $enrollment = $account['enrollment'];
        $old = $this->oldAccounts($enrollment);
        $payments = PaymentLine::query()->with('payment')
            ->where('enrollment_id', $enrollment->id)
            ->where('kind', '!=', LineKind::Other->value)
            ->whereHas('payment', fn ($q) => $q->where('status', PaymentStatus::Valid))
            ->get()
            ->sortBy(fn (PaymentLine $line) => [$line->payment->paid_on, $line->id])
            ->values();

        return [
            'account' => $account,
            'old_accounts' => $old,
            'payments' => $payments,
            'total_due' => round(max(0, $account['balance']) + max(0, $old), 2),
            'due_now' => round(max(0, $account['due_now']) + max(0, $old), 2),
        ];
    }

    /**
     * Promissory Note Monitoring: active notes with what was paid on that term since the note and the term balance.
     *
     * @return Collection<int, array{note: PromissoryNote, paid_since: float, balance: float, days_left: int, status: string}>
     */
    public function promissoryNotes(?int $termId = null): Collection
    {
        $today = today();

        return PromissoryNote::query()->with(['student', 'term.schoolYear'])
            ->where('status', PromissoryStatus::Active)
            ->when($termId, fn ($q) => $q->where('term_id', $termId))
            ->orderBy('promised_on')
            ->get()
            ->map(function (PromissoryNote $note) use ($today) {
                $enrollment = Enrollment::query()->where('student_id', $note->student_id)->where('term_id', $note->term_id)->first();
                $row = $enrollment ? $this->accounts(['student_id' => $note->student_id, 'term_id' => $note->term_id])->first() : null;
                $paidSince = $enrollment ? round((float) PaymentLine::query()->where('enrollment_id', $enrollment->id)
                    ->where('kind', '!=', LineKind::Other->value)
                    ->whereHas('payment', fn ($q) => $q->where('status', PaymentStatus::Valid)->whereDate('paid_on', '>=', $note->created_at->toDateString()))
                    ->sum('amount'), 2) : 0.0;
                $balance = (float) ($row['balance'] ?? 0);
                $daysLeft = (int) $today->diffInDays($note->promised_on, false);

                return [
                    'note' => $note,
                    'paid_since' => $paidSince,
                    'balance' => $balance,
                    'days_left' => $daysLeft,
                    'status' => match (true) {
                        $paidSince >= (float) $note->amount || $balance <= 0 => 'Kept',
                        $daysLeft < 0 => 'Overdue',
                        $daysLeft <= 7 => 'Due this week',
                        default => 'Not yet due',
                    },
                ];
            });
    }

    /** Label of an account in a summary group. */
    public function groupLabel(Enrollment $enrollment, string $groupBy): string
    {
        return match ($groupBy) {
            'program' => $enrollment->program ? trim($enrollment->program->code.' - '.$enrollment->program->name) : 'No course ('.($enrollment->gradeLevel?->department?->getLabel() ?? 'Basic Education').')',
            'grade_level' => sprintf('%02d %s', $enrollment->gradeLevel?->sort_order ?? 99, $enrollment->gradeLevel?->name ?? 'No year level'),
            'section' => $enrollment->section?->name ?? 'No section',
            default => $enrollment->gradeLevel?->department?->getLabel() ?? 'No department',
        };
    }

    /** @param  array<string, mixed>  $filters */
    private function query(array $filters): Builder
    {
        $department = Department::tryFrom((string) ($filters['department'] ?? ''));

        return Enrollment::query()
            ->when($filters['term_id'] ?? null, fn ($q, $term) => $q->where('term_id', $term))
            ->when($filters['school_year_id'] ?? null, fn ($q, $year) => $q->whereHas('term', fn ($t) => $t->where('school_year_id', $year)))
            ->when($filters['student_id'] ?? null, fn ($q, $student) => $q->where('student_id', $student))
            ->when($filters['program_id'] ?? null, fn ($q, $program) => $q->where('program_id', $program))
            ->when($filters['grade_level_id'] ?? null, fn ($q, $level) => $q->where('grade_level_id', $level))
            ->when($filters['section_id'] ?? null, fn ($q, $section) => $q->where('section_id', $section))
            ->when($department, fn ($q) => $q->whereHas('gradeLevel', fn ($l) => $l->where('department', $department)))
            ->where(fn ($q) => $q->whereIn('id', Assessment::query()->select('enrollment_id'))
                ->orWhereIn('id', PaymentLine::query()->whereNotNull('enrollment_id')->select('enrollment_id'))
                ->orWhereIn('id', FeeAdjustment::query()->select('enrollment_id')));
    }

    /**
     * Unpaid installments by days past due. An installment without a due date (full payment, added charges) is due
     * from the assessment date.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array{aging: array<string, float>, next_due: ?CarbonInterface, oldest_due: ?CarbonInterface}
     */
    private function age(array $rows, ?Assessment $assessment, CarbonInterface $today): array
    {
        $aging = array_fill_keys(array_keys(self::BUCKETS), 0.0);
        $next = $oldest = null;
        foreach ($rows as $row) {
            if ($row['remaining'] <= 0) {
                continue;
            }
            $due = $row['due_on'] ?? $assessment?->assessed_at ?? $assessment?->created_at ?? $today;
            $due = Carbon::parse($due)->startOfDay();
            $days = (int) $due->diffInDays($today, false);
            $bucket = match (true) {
                $days < 0 => 'not_due',
                $days <= 30 => 'd0_30',
                $days <= 60 => 'd31_60',
                $days <= 90 => 'd61_90',
                default => 'over_90',
            };
            $aging[$bucket] = round($aging[$bucket] + $row['remaining'], 2);
            if ($days < 0) {
                $next ??= $due;
            } else {
                $oldest ??= $due;
            }
        }

        return ['aging' => $aging, 'next_due' => $next, 'oldest_due' => $oldest];
    }
}
