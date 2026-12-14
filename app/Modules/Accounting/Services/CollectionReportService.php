<?php

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Enums\AdjustmentType;
use App\Modules\Accounting\Enums\LineKind;
use App\Modules\Accounting\Enums\PaymentMethod;
use App\Modules\Accounting\Enums\PaymentStatus;
use App\Modules\Accounting\Models\Assessment;
use App\Modules\Accounting\Models\FeeAdjustment;
use App\Modules\Accounting\Models\Payment;
use App\Modules\Accounting\Models\PaymentLine;
use App\Modules\Registrar\Models\Term;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Collection reports (Fees & Assessment > Collections): collections of a period by day, month, cashier or payment
 * method; by fee type; the OR register with cancelled ORs and missing numbers; discounts and scholarships granted.
 * Only valid ORs count as collections; cancelled ORs are listed apart.
 */
class CollectionReportService
{
    /** Ways to group the Collection Summary. */
    public const GROUPS = ['day' => 'Day', 'month' => 'Month', 'cashier' => 'Cashier', 'method' => 'Payment method'];

    /** Missing OR numbers listed at most (a range typed wrong could otherwise list millions). */
    public const MAX_GAPS = 300;

    /**
     * Report filters from a page's form state or a printout's query string.
     *
     * @param  array<string, mixed>  $input
     * @return array{from: string, to: string, cashier_id?: int, group_by?: string, term_id?: int}
     */
    public static function filtersFrom(array $input): array
    {
        $date = fn (string $key, string $default) => rescue(fn () => filled($input[$key] ?? null) ? Carbon::parse($input[$key])->toDateString() : null, null, false) ?? $default;
        $from = $date('from', today()->startOfMonth()->toDateString());
        $to = $date('to', today()->toDateString());

        return array_filter([
            'from' => min($from, $to),
            'to' => max($from, $to),
            'cashier_id' => (int) ($input['cashier_id'] ?? 0) ?: null,
            'group_by' => array_key_exists($input['group_by'] ?? '', self::GROUPS) ? $input['group_by'] : null,
            'term_id' => (int) ($input['term_id'] ?? 0) ?: null,
        ], fn ($value) => $value !== null);
    }

    /**
     * Collection Summary: valid ORs of the period grouped, with the amount per payment method.
     *
     * @param  array<string, mixed>  $filters
     * @return array{rows: Collection<int, array<string, mixed>>, total: array<string, mixed>, cancelled: int, cancelled_amount: float, methods: array<string, string>, groupLabel: string}
     */
    public function summary(array $filters): array
    {
        $groupBy = $filters['group_by'] ?? 'day';
        $payments = $this->payments($filters);
        $valid = $payments->reject->isCancelled();
        $cancelled = $payments->filter->isCancelled();

        $rows = $valid->groupBy(fn (Payment $p) => match ($groupBy) {
            'month' => $p->paid_on->format('Y-m'),
            'cashier' => $p->receiver?->name ?? '-',
            'method' => $p->method->getLabel(),
            default => $p->paid_on->toDateString(),
        })->map(fn (Collection $group, string $key) => [
            'label' => match ($groupBy) {
                'month' => Carbon::createFromFormat('Y-m', $key)->format('F Y'),
                'day' => Carbon::parse($key)->format('D, M j, Y'),
                default => $key,
            },
            'key' => $key,
            ...$this->totals($group),
        ])->sortBy('key')->values();

        return [
            'rows' => $rows,
            'total' => ['label' => 'Total', ...$this->totals($valid)],
            'cancelled' => $cancelled->count(),
            'cancelled_amount' => round((float) $cancelled->sum('total'), 2),
            'methods' => collect(PaymentMethod::cases())->mapWithKeys(fn (PaymentMethod $m) => [$m->value => $m->getLabel()])->all(),
            'groupLabel' => self::GROUPS[$groupBy],
        ];
    }

    /**
     * Collections by Fee Type: downpayments, payments on account per department, and each non-tuition fee sold.
     *
     * @param  array<string, mixed>  $filters
     * @return array{sections: array<int, array{label: string, rows: Collection<int, array{label: string, count: int, amount: float}>, total: float}>, total: float}
     */
    public function byFeeType(array $filters): array
    {
        $lines = PaymentLine::query()->with(['enrollment.gradeLevel', 'payment'])
            ->whereHas('payment', fn ($q) => $this->period($q, $filters)->where('status', PaymentStatus::Valid))
            ->get();

        $rows = fn (Collection $group, callable $label) => $group->groupBy($label)
            ->map(fn (Collection $lines, string $label) => ['label' => $label, 'count' => $lines->pluck('payment_id')->unique()->count(), 'amount' => round((float) $lines->sum('amount'), 2)])
            ->sortBy('label')->values();
        $department = fn (PaymentLine $l) => $l->enrollment?->gradeLevel?->department?->getLabel() ?? 'Not enrolled yet';

        $sections = [
            ['label' => 'Payments on account (tuition, miscellaneous and other assessed fees)', 'rows' => $rows($lines->where('kind', LineKind::Account), $department)],
            ['label' => 'Downpayments', 'rows' => $rows($lines->where('kind', LineKind::Downpayment), $department)],
            ['label' => 'Other school fees and sales', 'rows' => $rows($lines->where('kind', LineKind::Other), fn (PaymentLine $l) => trim((string) $l->description) ?: 'Other')],
        ];
        foreach ($sections as $i => $section) {
            $sections[$i]['total'] = round((float) $section['rows']->sum('amount'), 2);
        }

        return ['sections' => $sections, 'total' => round((float) $lines->sum('amount'), 2)];
    }

    /**
     * OR Register: every OR of the period in number order, cancelled ones included, and the numbers missing between
     * the first and last OR of each numbering series (same prefix and length).
     *
     * @param  array<string, mixed>  $filters
     * @return array{payments: Collection<int, Payment>, valid: int, cancelled: int, total: float, gaps: array<int, string>, gap_count: int}
     */
    public function register(array $filters): array
    {
        $payments = $this->payments($filters)->sortBy(fn (Payment $p) => [strlen($p->or_no), $p->or_no])->values();
        $gaps = [];
        $gapCount = 0;
        $series = $payments->filter(fn (Payment $p) => preg_match('/^(.*?)(\d+)$/', $p->or_no))
            ->groupBy(fn (Payment $p) => preg_replace('/\d+$/', '', $p->or_no).'|'.strlen($p->or_no));
        foreach ($series as $key => $group) {
            [$prefix, $length] = explode('|', $key);
            $numbers = $group->map(fn (Payment $p) => (int) substr($p->or_no, strlen($prefix)))->unique()->sort()->values();
            $present = array_flip($numbers->all());
            for ($n = $numbers->first(); $n <= $numbers->last(); $n++) {
                if (! isset($present[$n])) {
                    $gapCount++;
                    if (count($gaps) < self::MAX_GAPS) {
                        $gaps[] = $prefix.str_pad((string) $n, (int) $length - strlen($prefix), '0', STR_PAD_LEFT);
                    }
                }
            }
        }
        $valid = $payments->reject->isCancelled();

        return [
            'payments' => $payments,
            'valid' => $valid->count(),
            'cancelled' => $payments->count() - $valid->count(),
            'total' => round((float) $valid->sum('total'), 2),
            'gaps' => $gaps,
            'gap_count' => $gapCount,
        ];
    }

    /**
     * Discounts & Scholarships of a semester: payment scheme discounts and discount / scholarship adjustments, by
     * kind with each student.
     *
     * @param  array<string, mixed>  $filters
     * @return array{groups: Collection<int, array{label: string, type: string, rows: Collection<int, array<string, mixed>>, count: int, amount: float}>, total: float, students: int, term: ?Term}
     */
    public function discounts(array $filters): array
    {
        $termId = $filters['term_id'] ?? Term::current()?->id;
        $rows = collect();

        Assessment::query()->with(['scheme', 'enrollment.student', 'enrollment.gradeLevel', 'enrollment.program'])
            ->where('discount', '>', 0)
            ->whereHas('enrollment', fn ($q) => $q->where('term_id', $termId))
            ->get()
            ->each(fn (Assessment $a) => $rows->push([
                'group' => 'Payment scheme: '.($a->scheme?->name ?? 'discount'), 'type' => 'Scheme discount',
                'enrollment' => $a->enrollment, 'detail' => rtrim(rtrim(number_format((float) ($a->scheme?->tuition_discount_percent ?? 0), 2), '0'), '.').'% of tuition',
                'amount' => (float) $a->discount, 'date' => $a->assessed_at,
            ]));

        FeeAdjustment::query()->with(['enrollment.student', 'enrollment.gradeLevel', 'enrollment.program'])
            ->whereIn('type', [AdjustmentType::Discount, AdjustmentType::Scholarship])
            ->whereHas('enrollment', fn ($q) => $q->where('term_id', $termId))
            ->get()
            ->each(fn (FeeAdjustment $a) => $rows->push([
                'group' => trim((string) $a->description) ?: $a->type->getLabel(), 'type' => $a->type->getLabel(),
                'enrollment' => $a->enrollment, 'detail' => $a->percent ? rtrim(rtrim(number_format((float) $a->percent, 2), '0'), '.').'%' : ($a->reason ?? ''),
                'amount' => (float) $a->amount, 'date' => $a->adjusted_on,
            ]));

        $groups = $rows->groupBy('group')->map(fn (Collection $group, string $label) => [
            'label' => $label,
            'type' => $group->first()['type'],
            'rows' => $group->sortBy(fn (array $r) => mb_strtoupper($r['enrollment']->student->last_name ?? ''))->values(),
            'count' => $group->count(),
            'amount' => round((float) $group->sum('amount'), 2),
        ])->sortBy('label')->values();

        return [
            'groups' => $groups,
            'total' => round((float) $rows->sum('amount'), 2),
            'students' => $rows->pluck('enrollment.student_id')->unique()->count(),
            'term' => $termId ? Term::query()->with('schoolYear')->find($termId) : null,
        ];
    }

    /**
     * Valid collections per month, oldest first (dashboard chart).
     *
     * @return array<string, float> "Jan 2026" => amount
     */
    public function perMonth(int $months = 6): array
    {
        $start = today()->startOfMonth()->subMonths($months - 1);
        $byMonth = Payment::query()->where('status', PaymentStatus::Valid)->whereDate('paid_on', '>=', $start->toDateString())
            ->get(['paid_on', 'total'])
            ->groupBy(fn (Payment $p) => $p->paid_on->format('Y-m'))
            ->map(fn (Collection $group) => round((float) $group->sum('total'), 2));

        $result = [];
        for ($month = $start->copy(); $month->lte(today()); $month->addMonth()) {
            $result[$month->format('M Y')] = (float) ($byMonth[$month->format('Y-m')] ?? 0);
        }

        return $result;
    }

    /** Valid collections from a date to today. */
    public function collectedSince(string $from): float
    {
        return round((float) Payment::query()->where('status', PaymentStatus::Valid)->whereDate('paid_on', '>=', $from)->whereDate('paid_on', '<=', today()->toDateString())->sum('total'), 2);
    }

    /** @return Collection<int, Payment> ORs of the period (cancelled included) */
    private function payments(array $filters): Collection
    {
        return $this->period(Payment::query()->with(['student', 'receiver', 'lines']), $filters)
            ->orderBy('paid_on')->orderBy('or_no')->get();
    }

    private function period($query, array $filters)
    {
        return $query->whereDate('paid_on', '>=', $filters['from'])->whereDate('paid_on', '<=', $filters['to'])
            ->when($filters['cashier_id'] ?? null, fn ($q, $cashier) => $q->where('received_by', $cashier));
    }

    /**
     * @param  Collection<int, Payment>  $payments
     * @return array{ors: int, by_method: array<string, float>, total: float}
     */
    private function totals(Collection $payments): array
    {
        return [
            'ors' => $payments->count(),
            'by_method' => collect(PaymentMethod::cases())->mapWithKeys(fn (PaymentMethod $m) => [$m->value => round((float) $payments->where('method', $m)->sum('total'), 2)])->all(),
            'total' => round((float) $payments->sum('total'), 2),
        ];
    }
}
