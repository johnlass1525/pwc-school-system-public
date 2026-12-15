<?php

namespace App\Modules\Payroll\Services;

use App\Modules\Payroll\Models\PayrollLine;
use App\Modules\Payroll\Models\PayrollRun;
use Illuminate\Support\Collection;

/**
 * 13th Month Pay report of a year (Payroll > Reports): per employee, the basic pay earned each month from regular
 * payroll (basic less late, undertime, absences and leave without pay; posted and draft cut-offs), the 13th month
 * accrued so far (1/12 of it), and, once the year's 13th month payroll exists, its 13th month pay, tax and net.
 */
class ThirteenthMonthReportService
{
    /**
     * @return array{
     *     year: int,
     *     run: PayrollRun|null,
     *     cutoffs: array{posted: int, draft: int},
     *     rows: Collection<int, array{employee_no: string, name: string, months: array<int, float>, earned: float, accrued: float, thirteenth: float|null, projected: float|null, tax: float|null, net: float|null}>,
     *     totals: array{months: array<int, float>, earned: float, accrued: float, thirteenth: float, tax: float, net: float}
     * }
     */
    public function report(int $year): array
    {
        $regular = PayrollLine::query()->with(['employee', 'run'])
            ->whereHas('run', fn ($q) => $q->where(['type' => 'regular', 'period_year' => $year]))->get();
        $run = PayrollRun::query()->where(['type' => 'thirteenth_month', 'period_year' => $year])->first();
        $thirteenth = $run ? $run->lines()->with('employee')->get()->keyBy('employee_id') : collect();
        $runs = $regular->pluck('run')->unique('id');

        $employees = $regular->pluck('employee')->merge($thirteenth->pluck('employee'))->filter()->unique('id')
            ->sortBy(fn ($e) => mb_strtolower($e->last_name.' '.$e->first_name))->values();

        $rows = $employees->map(function ($employee) use ($regular, $thirteenth): array {
            $months = array_fill(1, 12, 0.0);
            foreach ($regular->where('employee_id', $employee->id) as $line) {
                $months[$line->run->period_month] += max(0, (float) $line->basic - (float) $line->absence_deduction);
            }
            $months = array_map(fn (float $amount) => round($amount, 2), $months);
            $earned = round(array_sum($months), 2);
            $line = $thirteenth->get($employee->id);

            return [
                'employee_no' => (string) $employee->employee_no,
                'name' => $employee->full_name,
                'months' => $months,
                'earned' => $earned,
                'accrued' => round($earned / 12, 2),
                'thirteenth' => $line ? (float) $line->basic : null,
                'projected' => $line ? round((float) ($line->details['thirteenth_month']['projected'] ?? 0) / 12, 2) : null,
                'tax' => $line ? (float) $line->withholding_tax : null,
                'net' => $line ? (float) $line->net : null,
            ];
        });

        return [
            'year' => $year,
            'run' => $run,
            'cutoffs' => ['posted' => $runs->where('status', 'posted')->count(), 'draft' => $runs->where('status', '!=', 'posted')->count()],
            'rows' => $rows,
            'totals' => [
                'months' => array_combine(range(1, 12), array_map(fn (int $m) => round($rows->sum(fn ($r) => $r['months'][$m]), 2), range(1, 12))),
                'earned' => round($rows->sum('earned'), 2),
                'accrued' => round($rows->sum('accrued'), 2),
                'thirteenth' => round($rows->sum(fn ($r) => (float) $r['thirteenth']), 2),
                'tax' => round($rows->sum(fn ($r) => (float) $r['tax']), 2),
                'net' => round($rows->sum(fn ($r) => (float) $r['net']), 2),
            ],
        ];
    }

    /** "From 24 cut-offs of regular payroll (2 draft) · 13th month payroll: posted" */
    public static function basis(array $report): string
    {
        $cutoffs = $report['cutoffs']['posted'] + $report['cutoffs']['draft'];
        $text = "From {$cutoffs} cut-off".($cutoffs === 1 ? '' : 's').' of regular payroll'.($report['cutoffs']['draft'] ? " ({$report['cutoffs']['draft']} draft)" : '');

        return $text.' · 13th month payroll: '.($report['run'] ? $report['run']->status.', pay date '.$report['run']->pay_date?->format('M j, Y') : 'not yet generated');
    }
}
