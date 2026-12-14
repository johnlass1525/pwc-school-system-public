<?php

namespace App\Modules\Payroll\Exports;

use App\Modules\Payroll\Models\PayrollRun;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithTitle;

/** Second sheet of the Excel bank file: totals for checking against the bank, and employees not in the file. */
class BankFileSummarySheet implements FromArray, ShouldAutoSize, WithTitle
{
    /** @param  array{credits: Collection, excluded: Collection, total: float}  $file */
    public function __construct(private PayrollRun $run, private array $file) {}

    public function array(): array
    {
        $rows = [
            [config('app.name').' payroll bank file'],
            ['Payroll', $this->run->label],
            ['Credit date (pay date)', $this->run->pay_date->format('Y-m-d')],
            ['Employees credited', $this->file['credits']->count()],
            ['Total amount', $this->file['total']],
            [''],
            ['Not in the bank file (pay by cash or cheque)'],
            ['Employee no.', 'Name', 'Net pay', 'Reason'],
        ];
        foreach ($this->file['excluded'] as $e) {
            $rows[] = [$e['employee_no'], $e['name'], $e['amount'], $e['reason']];
        }
        if ($this->file['excluded']->isEmpty()) {
            $rows[] = ['None'];
        }

        return $rows;
    }

    public function title(): string
    {
        return 'Summary';
    }
}
