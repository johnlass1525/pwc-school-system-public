<?php

namespace App\Modules\Payroll\Services;

use App\Modules\Payroll\Models\LoanPayment;
use App\Modules\Payroll\Models\PayrollLine;
use App\Modules\Payroll\Models\PayrollRun;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Pay History (Payroll > Pay History): the breakdown of earnings and deductions in the payrolls of a range of months,
 * posted and drafts (drafts marked). By employee: each payroll a row and each earning / deduction a column. By item:
 * one earning or deduction, each employee a row and each payroll a column. Items are the payslip lines
 * (PayslipLayout), grouped by name without the part in brackets (e.g. "Holiday pay (2 days)" is "Holiday pay"); a
 * loan's advance or full payment is its own item, and payments outside payroll are shown too.
 */
class PayHistoryService
{
    public function __construct(private PayslipLayout $layout) {}

    /**
     * Each payroll of an employee is a row; loan payments outside payroll are rows too (only the loan's advance / full
     * payment column filled; not in gross, deductions or net).
     *
     * @return array{period: string, runs: Collection<int, PayrollRun>, earnings: list<string>, deductions: list<string>, employees: list<array<string, mixed>>, totals: array<string, mixed>}
     */
    public function byEmployee(?int $employeeId, string $from, string $to): array
    {
        $runs = $this->runs($from, $to);
        $entries = $this->lines($runs, $employeeId)->map(function (PayrollLine $line) use ($runs) {
            $run = $runs->firstWhere('id', $line->payroll_run_id);
            $items = $this->items($line, $run);

            return [
                'employee' => $line->employee,
                'sort' => $this->runSortKey($run),
                'payroll' => $this->runLabel($run),
                'draft' => ! $run->isPosted(),
                'outside' => false,
                'earnings' => $items['earnings'],
                'deductions' => $items['deductions'],
                'gross' => round((float) $line->gross, 2),
                'total_deductions' => round(array_sum($items['deductions']), 2),
                'net' => round((float) $line->net, 2),
            ];
        })->merge($this->outsidePayments($from, $to, $employeeId)->map(fn (LoanPayment $payment) => [
            'employee' => $payment->payItem->employee,
            'sort' => $payment->paid_on->format('Ymd').'1',
            'payroll' => 'Paid outside payroll, '.$payment->paid_on->format('M j, Y').(filled($payment->reference) ? " (ref. {$payment->reference})" : ''),
            'draft' => false,
            'outside' => true,
            'earnings' => [],
            'deductions' => [self::paymentItem($payment) => round((float) $payment->amount, 2)],
            'gross' => null,
            'total_deductions' => null,
            'net' => null,
        ]))->filter(fn (array $entry) => $entry['employee'] !== null);

        $earnings = array_values(array_unique($entries->flatMap(fn (array $e) => array_keys($e['earnings']))->all()));
        $deductions = array_values(array_unique($entries->flatMap(fn (array $e) => array_keys($e['deductions']))->all()));
        $employees = $entries->groupBy(fn (array $e) => $e['employee']->id)->map(function (Collection $own) {
            $rows = $own->sortBy('sort')->map(fn (array $e) => collect($e)->except(['employee', 'sort'])->all())->values();
            $employee = $own->first()['employee'];

            return [
                'name' => $employee->full_name,
                'employee_no' => $employee->employee_no,
                'rows' => $rows->all(),
                'totals' => $this->sumRows($rows),
            ];
        })->sortBy('name')->values();

        return [
            'period' => $this->periodLabel($from, $to),
            'runs' => $runs,
            'earnings' => self::ordered($earnings, ['Basic Pay', '13th Month Pay', 'Tardiness', 'Undertime', 'Absences', 'Leave Without Pay']),
            'deductions' => self::ordered($deductions, ['SSS/EC Premiums', 'PhilHealth Premiums', 'HDMF Premiums', 'PERAA', 'W/ Tax']),
            'employees' => $employees->all(),
            'totals' => $this->sumRows($employees->pluck('totals')),
        ];
    }

    /**
     * One item: each employee a row, each payroll with it a column, and "Outside payroll" for loan payments made
     * outside payroll in the range.
     *
     * @return array{period: string, item: string|null, kind: string|null, runs: Collection<int, PayrollRun>, columns: array<int|string, string>, rows: list<array<string, mixed>>, totals: array<int|string, float>}
     */
    public function byItem(?string $item, string $from, string $to): array
    {
        $runs = $this->runs($from, $to);
        $kind = null;
        $amounts = [];
        $employees = [];
        foreach ($this->lines($runs, null) as $line) {
            $items = $this->items($line, $runs->firstWhere('id', $line->payroll_run_id));
            foreach (['earnings', 'deductions'] as $group) {
                if ($item !== null && array_key_exists($item, $items[$group])) {
                    $amounts[$line->employee_id][$line->payroll_run_id] = $items[$group][$item];
                    $employees[$line->employee_id] = $line->employee;
                    $kind = $group;
                }
            }
        }
        foreach ($this->outsidePayments($from, $to, null) as $payment) {
            if ($item !== null && self::paymentItem($payment) === $item && $payment->payItem->employee) {
                $employeeId = $payment->payItem->employee_id;
                $amounts[$employeeId]['outside'] = round(($amounts[$employeeId]['outside'] ?? 0) + (float) $payment->amount, 2);
                $employees[$employeeId] = $payment->payItem->employee;
                $kind = 'deductions';
            }
        }
        $rows = collect($amounts)->map(fn (array $own, int $employeeId) => [
            'name' => $employees[$employeeId]->full_name,
            'employee_no' => $employees[$employeeId]->employee_no,
            'amounts' => $own,
            'total' => round(array_sum($own), 2),
        ])->sortBy('name')->values();
        $columns = $runs->filter(fn (PayrollRun $run) => $rows->contains(fn (array $row) => array_key_exists($run->id, $row['amounts'])))
            ->mapWithKeys(fn (PayrollRun $run) => [$run->id => $this->runLabel($run, short: true).($run->isPosted() ? '' : ' (draft)')])->all();
        if ($rows->contains(fn (array $row) => array_key_exists('outside', $row['amounts']))) {
            $columns['outside'] = 'Outside payroll';
        }

        return [
            'period' => $this->periodLabel($from, $to),
            'item' => $item,
            'kind' => $kind,
            'runs' => $runs,
            'columns' => $columns,
            'rows' => $rows->all(),
            'totals' => collect($columns)->keys()->mapWithKeys(fn (int|string $key) => [$key => round((float) $rows->sum(fn (array $r) => $r['amounts'][$key] ?? 0), 2)])->all()
                + ['total' => round((float) $rows->sum('total'), 2)],
        ];
    }

    /**
     * Earning and deduction items in the payrolls of the range (and loan payments outside payroll), for the item
     * filter: name => "Earning: name".
     *
     * @return array<string, string>
     */
    public function itemOptions(string $from, string $to): array
    {
        $runs = $this->runs($from, $to);
        $options = ['earnings' => [], 'deductions' => []];
        foreach ($this->lines($runs, null) as $line) {
            $items = $this->items($line, $runs->firstWhere('id', $line->payroll_run_id));
            foreach (['earnings', 'deductions'] as $group) {
                foreach (array_keys($items[$group]) as $name) {
                    $options[$group][$name] = ($group === 'earnings' ? 'Earning: ' : 'Deduction: ').$name;
                }
            }
        }
        foreach ($this->outsidePayments($from, $to, null) as $payment) {
            $options['deductions'][self::paymentItem($payment)] = 'Deduction: '.self::paymentItem($payment);
        }

        return $options['earnings'] + $options['deductions'];
    }

    /**
     * Loan payments outside payroll (cash / bank) dated in the range.
     *
     * @return Collection<int, LoanPayment>
     */
    private function outsidePayments(string $from, string $to, ?int $employeeId): Collection
    {
        [$start, $end] = [$this->month($from), $this->month($to)];
        if ($start->gt($end)) {
            [$start, $end] = [$end, $start];
        }

        return LoanPayment::query()->with('payItem.employee')->where('method', 'cash')
            ->whereDate('paid_on', '>=', $start->toDateString())->whereDate('paid_on', '<=', $end->copy()->endOfMonth()->toDateString())
            ->when($employeeId, fn ($q) => $q->whereHas('payItem', fn ($i) => $i->withTrashed()->where('employee_id', $employeeId)))
            ->orderBy('paid_on')->orderBy('id')->get();
    }

    /** The item a loan payment outside payroll shows under: "Computer loan (advance payment)" or "(full payment)". */
    private static function paymentItem(LoanPayment $payment): string
    {
        return $payment->payItem->name.($payment->full_balance ? ' (full payment)' : ' (advance payment)');
    }

    private function runSortKey(PayrollRun $run): string
    {
        $date = $run->isThirteenthMonth() ? Carbon::create($run->period_year, 12, 31) : $run->period_to;

        return $date->format('Ymd').'0';
    }

    /**
     * Payrolls (regular and 13th month, posted and drafts) whose month is in the range, in order. 13th month pay
     * counts in December.
     *
     * @param  string  $from  "YYYY-MM"
     * @param  string  $to  "YYYY-MM"
     * @return Collection<int, PayrollRun>
     */
    public function runs(string $from, string $to): Collection
    {
        [$from, $to] = [$this->month($from), $this->month($to)];
        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }

        return PayrollRun::query()->orderBy('period_year')->orderBy('period_month')->orderBy('cutoff')->get()
            ->filter(function (PayrollRun $run) use ($from, $to) {
                $month = Carbon::create($run->period_year, $run->isThirteenthMonth() ? 12 : $run->period_month, 1);

                return $month->betweenIncluded($from, $to);
            })
            ->sortBy(fn (PayrollRun $run) => sprintf('%04d%02d%d', $run->period_year, $run->isThirteenthMonth() ? 12 : $run->period_month, $run->isThirteenthMonth() ? 3 : $run->cutoff))
            ->values();
    }

    /**
     * @param  Collection<int, PayrollRun>  $runs
     * @return Collection<int, PayrollLine>
     */
    private function lines(Collection $runs, ?int $employeeId): Collection
    {
        return PayrollLine::query()->with('employee')->whereIn('payroll_run_id', $runs->modelKeys())
            ->when($employeeId, fn ($q) => $q->where('employee_id', $employeeId))->get();
    }

    /**
     * Payslip items of a line by name (amounts of the same name added): earnings (absences negative) and deductions.
     *
     * @return array{earnings: array<string, float>, deductions: array<string, float>}
     */
    private function items(PayrollLine $line, PayrollRun $run): array
    {
        $items = $this->layout->items($line, $run);
        $group = fn (array $rows) => collect($rows)->groupBy(fn (array $row) => self::itemName($row[0]))
            ->map(fn (Collection $same) => round((float) $same->sum(1), 2))->all();

        return ['earnings' => $group($items['earnings']), 'deductions' => $group($items['deductions'])];
    }

    /**
     * Columns in payslip order: the standard items first (in that order), then the others as they first appear.
     *
     * @param  list<string>  $names
     * @param  list<string>  $first
     * @return list<string>
     */
    private static function ordered(array $names, array $first): array
    {
        return [...array_values(array_intersect($first, $names)), ...array_values(array_diff($names, $first))];
    }

    /**
     * An item's name without the part in brackets ("Holiday pay (2 days)" is "Holiday pay"), except a loan's advance
     * or full payment, which stays its own item ("Computer loan (advance payment)").
     */
    public static function itemName(string $label): string
    {
        if (preg_match('/\((advance|full) payment\)$/', $label)) {
            return $label;
        }

        return trim(preg_replace('/\s*\([^()]*\)\s*$/', '', $label)) ?: $label;
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return array{earnings: array<string, float>, deductions: array<string, float>, gross: float, total_deductions: float, net: float}
     */
    private function sumRows(Collection $rows): array
    {
        $sum = fn (string $group) => $rows->reduce(function (array $carry, array $row) use ($group) {
            foreach ($row[$group] as $name => $amount) {
                $carry[$name] = round(($carry[$name] ?? 0) + $amount, 2);
            }

            return $carry;
        }, []);

        return [
            'earnings' => $sum('earnings'),
            'deductions' => $sum('deductions'),
            'gross' => round((float) $rows->sum('gross'), 2),
            'total_deductions' => round((float) $rows->sum('total_deductions'), 2),
            'net' => round((float) $rows->sum('net'), 2),
        ];
    }

    private function runLabel(PayrollRun $run, bool $short = false): string
    {
        if ($run->isThirteenthMonth()) {
            return "13th month {$run->period_year}";
        }
        $month = Carbon::create($run->period_year, $run->period_month, 1);

        return ($short ? $month->format('M Y') : $month->format('F Y')).' '.($run->cutoff === 1 ? '1st' : '2nd');
    }

    private function periodLabel(string $from, string $to): string
    {
        [$from, $to] = [$this->month($from), $this->month($to)];
        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }

        return $from->equalTo($to) ? $from->format('F Y') : $from->format('F Y').' - '.$to->format('F Y');
    }

    private function month(string $value): Carbon
    {
        return preg_match('/^(\d{4})-(\d{1,2})$/', $value, $m) && (int) $m[2] >= 1 && (int) $m[2] <= 12
            ? Carbon::create((int) $m[1], (int) $m[2], 1)
            : today()->startOfMonth();
    }
}
