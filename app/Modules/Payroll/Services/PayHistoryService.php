<?php

namespace App\Modules\Payroll\Services;

use App\Modules\Payroll\Models\PayrollLine;
use App\Modules\Payroll\Models\PayrollRun;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Pay History (Payroll > Pay History): the breakdown of earnings and deductions in the payrolls of a range of months,
 * posted and drafts (drafts marked). By employee: each payroll a row and each earning / deduction a column. By item:
 * one earning or deduction, each employee a row and each payroll a column. Items are the payslip lines
 * (PayslipLayout), grouped by name without the part in brackets (e.g. "Holiday pay (2 days)" is "Holiday pay").
 */
class PayHistoryService
{
    public function __construct(private PayslipLayout $layout) {}

    /**
     * @return array{period: string, runs: Collection<int, PayrollRun>, earnings: list<string>, deductions: list<string>, employees: list<array<string, mixed>>, totals: array<string, mixed>}
     */
    public function byEmployee(?int $employeeId, string $from, string $to): array
    {
        $runs = $this->runs($from, $to);
        $lines = $this->lines($runs, $employeeId);
        $earnings = [];
        $deductions = [];
        $employees = $lines->groupBy('employee_id')->map(function (Collection $own) use ($runs, &$earnings, &$deductions) {
            $rows = $runs->filter(fn (PayrollRun $run) => $own->contains('payroll_run_id', $run->id))->map(function (PayrollRun $run) use ($own, &$earnings, &$deductions) {
                $line = $own->firstWhere('payroll_run_id', $run->id);
                $items = $this->items($line, $run);
                $earnings = array_values(array_unique([...$earnings, ...array_keys($items['earnings'])]));
                $deductions = array_values(array_unique([...$deductions, ...array_keys($items['deductions'])]));

                return [
                    'payroll' => $this->runLabel($run),
                    'draft' => ! $run->isPosted(),
                    'earnings' => $items['earnings'],
                    'deductions' => $items['deductions'],
                    'gross' => round((float) $line->gross, 2),
                    'total_deductions' => round(array_sum($items['deductions']), 2),
                    'net' => round((float) $line->net, 2),
                ];
            })->values();
            $employee = $own->first()->employee;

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
     * @return array{period: string, item: string|null, kind: string|null, runs: Collection<int, PayrollRun>, columns: array<int, string>, rows: list<array<string, mixed>>, totals: array<int|string, float>}
     */
    public function byItem(?string $item, string $from, string $to): array
    {
        $runs = $this->runs($from, $to);
        $lines = $this->lines($runs, null);
        $kind = null;
        $rows = $lines->groupBy('employee_id')->map(function (Collection $own) use ($runs, $item, &$kind) {
            $amounts = [];
            foreach ($own as $line) {
                $items = $this->items($line, $runs->firstWhere('id', $line->payroll_run_id));
                foreach (['earnings', 'deductions'] as $group) {
                    if ($item !== null && array_key_exists($item, $items[$group])) {
                        $amounts[$line->payroll_run_id] = $items[$group][$item];
                        $kind = $group;
                    }
                }
            }
            $employee = $own->first()->employee;

            return ['name' => $employee->full_name, 'employee_no' => $employee->employee_no, 'amounts' => $amounts, 'total' => round(array_sum($amounts), 2)];
        })->filter(fn (array $row) => $row['amounts'] !== [])->sortBy('name')->values();
        $columns = $runs->filter(fn (PayrollRun $run) => $rows->contains(fn (array $row) => array_key_exists($run->id, $row['amounts'])))
            ->mapWithKeys(fn (PayrollRun $run) => [$run->id => $this->runLabel($run, short: true).($run->isPosted() ? '' : ' (draft)')])->all();

        return [
            'period' => $this->periodLabel($from, $to),
            'item' => $item,
            'kind' => $kind,
            'runs' => $runs,
            'columns' => $columns,
            'rows' => $rows->all(),
            'totals' => collect($columns)->keys()->mapWithKeys(fn (int $id) => [$id => round((float) $rows->sum(fn (array $r) => $r['amounts'][$id] ?? 0), 2)])->all()
                + ['total' => round((float) $rows->sum('total'), 2)],
        ];
    }

    /**
     * Earning and deduction items in the payrolls of the range, for the item filter: name => "Earning: name".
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

        return $options['earnings'] + $options['deductions'];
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

    /** An item's name without the part in brackets: "Holiday pay (2 days)" is "Holiday pay". */
    public static function itemName(string $label): string
    {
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
