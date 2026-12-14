<?php

namespace App\Modules\Payroll\Exports;

use App\Modules\Payroll\Models\PayrollRun;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/** Excel bank file: the credits sheet (upload this) and a summary sheet. */
class BankFileWorkbook implements Export, WithMultipleSheets
{
    /** @param  array{credits: Collection, excluded: Collection, total: float}  $file */
    public function __construct(private PayrollRun $run, private array $file) {}

    public function sheets(): array
    {
        return [new BankFileExport($this->file['credits']), new BankFileSummarySheet($this->run, $this->file)];
    }
}
