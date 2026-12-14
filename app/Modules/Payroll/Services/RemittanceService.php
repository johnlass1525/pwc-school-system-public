<?php

namespace App\Modules\Payroll\Services;

use App\Modules\Payroll\Models\PayrollLine;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/** Monthly remittance reports from posted payroll: SSS, PhilHealth, Pag-IBIG, PERAA and withholding tax per employee. */
class RemittanceService
{
    public const TYPES = ['sss' => 'SSS', 'philhealth' => 'PhilHealth', 'pagibig' => 'Pag-IBIG', 'peraa' => 'PERAA', 'tax' => 'Withholding tax'];

    /** @return array{title: string, period: string, id_label: string, columns: array<string, string>, rows: Collection<int, array<string, mixed>>, totals: array<string, float>} */
    public function report(string $type, int $year, int $month): array
    {
        $type = array_key_exists($type, self::TYPES) ? $type : 'sss';
        $lines = PayrollLine::query()->with('employee')
            ->whereHas('run', fn ($q) => $q->where(['period_year' => $year, 'period_month' => $month, 'status' => 'posted']))
            ->get()->groupBy('employee_id');

        [$idLabel, $idField, $columns] = match ($type) {
            'sss' => ['SSS no.', 'sss_no', ['compensation' => 'Compensation', 'ee' => 'EE share', 'er' => 'ER share', 'ec' => 'EC', 'total' => 'Total']],
            'philhealth' => ['PhilHealth no.', 'philhealth_no', ['compensation' => 'Basic salary', 'ee' => 'EE share', 'er' => 'ER share', 'total' => 'Total']],
            'pagibig' => ['Pag-IBIG MID no.', 'pagibig_no', ['compensation' => 'Compensation', 'ee' => 'EE share', 'er' => 'ER share', 'total' => 'Total']],
            'peraa' => ['PERAA no.', 'peraa_no', ['compensation' => 'Basic salary', 'ee' => 'Employee share', 'er' => 'School share', 'total' => 'Premium']],
            'tax' => ['TIN', 'tin', ['compensation' => 'Gross compensation', 'taxable' => 'Taxable compensation', 'tax' => 'Tax withheld']],
        };

        $rows = $lines->map(function (Collection $own) use ($type, $idField) {
            $employee = $own->first()->employee;
            $sum = fn (string $c) => round((float) $own->sum($c), 2);
            $values = match ($type) {
                'sss' => ['ee' => $sum('sss_ee'), 'er' => $sum('sss_er'), 'ec' => $sum('sss_ec')],
                'philhealth' => ['ee' => $sum('philhealth_ee'), 'er' => $sum('philhealth_er')],
                'pagibig' => ['ee' => $sum('pagibig_ee'), 'er' => $sum('pagibig_er')],
                'peraa' => ['ee' => $sum('peraa_ee'), 'er' => $sum('peraa_er')],
                'tax' => ['taxable' => round((float) $own->sum(fn (PayrollLine $l) => $l->details['taxable'] ?? 0), 2), 'tax' => $sum('withholding_tax')],
            };

            return [
                'name' => $employee->full_name,
                'employee_no' => $employee->employee_no,
                'id_no' => (string) ($employee->{$idField} ?? ''),
                'compensation' => $type === 'tax' ? $sum('gross') : round($sum('basic') - $sum('absence_deduction'), 2),
                ...$values,
                'total' => round(array_sum(array_intersect_key($values, array_flip(['ee', 'er', 'ec']))), 2),
            ];
        })->filter(fn (array $r) => $type === 'tax' ? $r['compensation'] > 0 : $r['total'] > 0)
            ->sortBy('name')->values();

        return [
            'title' => $type === 'peraa' ? 'PERAA premium remittance list' : self::TYPES[$type].' remittance report',
            'period' => Carbon::create($year, $month, 1)->format('F Y'),
            'id_label' => $idLabel,
            'columns' => $columns,
            'rows' => $rows,
            'totals' => collect($columns)->keys()->mapWithKeys(fn (string $k) => [$k => round((float) $rows->sum($k), 2)])->all(),
        ];
    }
}
