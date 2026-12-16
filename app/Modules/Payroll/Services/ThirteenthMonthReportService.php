<?php

namespace App\Modules\Payroll\Services;

use App\Modules\Payroll\Models\PayrollLine;
use App\Modules\Payroll\Models\PayrollRun;
use Illuminate\Support\Collection;

/**
 * 13th Month Pay report of a year (Payroll > Reports): per employee, the basic pay earned each month from regular
 * payroll (basic less late, undertime, absences and leave without pay; posted and draft cut-offs), the 13th month
 * accrued in each half (1/12 of January to May, and of June to December), and the 13th month pay of each half's
 * payroll once generated, with tax and net.
 */
class ThirteenthMonthReportService
{
    /**
     * @return array{
     *     year: int,
     *     runs: array<int, PayrollRun|null>,
     *     cutoffs: array{posted: int, draft: int},
     *     rows: Collection<int, array{employee_no: string, name: string, months: array<int, float>, earned: float, accrued: array<int, float>, paid: array<int, float|null>, projected: array<int, float>, tax: float|null, net: float|null}>,
     *     totals: array{months: array<int, float>, earned: float, accrued: array<int, float>, paid: array<int, float>, tax: float, net: float}
     * }
     */
    public function report(int $year): array
    {
        $regular = PayrollLine::query()->with(['employee', 'run'])
            ->whereHas('run', fn ($q) => $q->where(['type' => 'regular', 'period_year' => $year]))->get();
        $runs = PayrollRun::query()->where(['type' => 'thirteenth_month', 'period_year' => $year])->get()->keyBy('cutoff');
        $runs = [1 => $runs->get(1), 2 => $runs->get(2)];
        $paid = collect($runs)->map(fn (?PayrollRun $run) => $run ? $run->lines()->with('employee')->get()->keyBy('employee_id') : collect());
        $regularRuns = $regular->pluck('run')->unique('id');

        $employees = $regular->pluck('employee')->merge($paid->flatten(1)->pluck('employee'))->filter()->unique('id')
            ->sortBy(fn ($e) => mb_strtolower($e->last_name.' '.$e->first_name))->values();

        $rows = $employees->map(function ($employee) use ($regular, $paid, $runs): array {
            $months = array_fill(1, 12, 0.0);
            foreach ($regular->where('employee_id', $employee->id) as $line) {
                $months[$line->run->period_month] += max(0, (float) $line->basic - (float) $line->absence_deduction);
            }
            $months = array_map(fn (float $amount) => round($amount, 2), $months);
            $row = ['employee_no' => (string) $employee->employee_no, 'name' => $employee->full_name, 'months' => $months,
                'earned' => round(array_sum($months), 2), 'accrued' => [], 'paid' => [], 'projected' => [], 'tax' => null, 'net' => null];
            foreach (PayrollRun::THIRTEENTH_MONTH_HALVES as $half => $range) {
                $row['accrued'][$half] = round(array_sum(array_slice($months, $range['from'] - 1, $range['to'] - $range['from'] + 1)) / 12, 2);
                $line = $paid[$half]->get($employee->id);
                $row['paid'][$half] = $line ? (float) $line->basic : ($runs[$half] ? 0.0 : null);
                $row['projected'][$half] = $line ? round((float) ($line->details['thirteenth_month']['projected'] ?? 0) / 12, 2) : 0.0;
                if ($line) {
                    $row['tax'] = round((float) $row['tax'] + (float) $line->withholding_tax, 2);
                    $row['net'] = round((float) $row['net'] + (float) $line->net, 2);
                }
            }

            return $row;
        });

        return [
            'year' => $year,
            'runs' => $runs,
            'cutoffs' => ['posted' => $regularRuns->where('status', 'posted')->count(), 'draft' => $regularRuns->where('status', '!=', 'posted')->count()],
            'rows' => $rows,
            'totals' => [
                'months' => array_combine(range(1, 12), array_map(fn (int $m) => round($rows->sum(fn ($r) => $r['months'][$m]), 2), range(1, 12))),
                'earned' => round($rows->sum('earned'), 2),
                'accrued' => [1 => round($rows->sum(fn ($r) => $r['accrued'][1]), 2), 2 => round($rows->sum(fn ($r) => $r['accrued'][2]), 2)],
                'paid' => [1 => round($rows->sum(fn ($r) => (float) $r['paid'][1]), 2), 2 => round($rows->sum(fn ($r) => (float) $r['paid'][2]), 2)],
                'tax' => round($rows->sum(fn ($r) => (float) $r['tax']), 2),
                'net' => round($rows->sum(fn ($r) => (float) $r['net']), 2),
            ],
        ];
    }

    /** True once either half's 13th month payroll exists (the paid, tax and net columns show). */
    public static function hasPayroll(array $report): bool
    {
        return collect($report['runs'])->filter()->isNotEmpty();
    }

    /** "From 2 cut-offs of regular payroll (1 draft) · 1st half (Jan-May): posted, pay date May 31, 2026 · 2nd half (Jun-Dec): not yet generated" */
    public static function basis(array $report): string
    {
        $cutoffs = $report['cutoffs']['posted'] + $report['cutoffs']['draft'];
        $text = "From {$cutoffs} cut-off".($cutoffs === 1 ? '' : 's').' of regular payroll'.($report['cutoffs']['draft'] ? " ({$report['cutoffs']['draft']} draft)" : '');
        foreach (PayrollRun::THIRTEENTH_MONTH_HALVES as $half => $range) {
            $run = $report['runs'][$half];
            $text .= " · {$range['label']}: ".($run ? $run->status.', pay date '.$run->pay_date?->format('M j, Y') : 'not yet generated');
        }

        return $text;
    }
}
