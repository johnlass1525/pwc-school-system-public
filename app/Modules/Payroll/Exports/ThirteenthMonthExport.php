<?php

namespace App\Modules\Payroll\Exports;

use App\Modules\Payroll\Models\PayrollRun;
use App\Modules\Payroll\Services\ThirteenthMonthReportService;
use Illuminate\Support\Carbon;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** 13th Month Pay report in Excel: one row per employee, accrued and paid per half, amounts as numbers, a bold TOTAL row. */
class ThirteenthMonthExport implements FromArray, ShouldAutoSize, WithStyles, WithTitle
{
    private const HEADER_ROW = 3;

    /** @param  array<string, mixed>  $report  ThirteenthMonthReportService::report() */
    public function __construct(private array $report) {}

    public function array(): array
    {
        $hasPayroll = ThirteenthMonthReportService::hasPayroll($this->report);
        $halves = array_column(PayrollRun::THIRTEENTH_MONTH_HALVES, 'label');
        $months = array_map(fn (int $m) => Carbon::create(2000, $m, 1)->format('M'), range(1, 12));
        $rows = [
            ["13th Month Pay {$this->report['year']}"],
            [ThirteenthMonthReportService::basis($this->report)],
            ['Employee no.', 'Employee', ...$months, 'Basic earned', ...array_map(fn ($h) => "Accrued {$h}", $halves),
                ...($hasPayroll ? [...array_map(fn ($h) => "13th month pay {$h}", $halves), 'Tax', 'Net'] : [])],
        ];
        foreach ($this->report['rows'] as $row) {
            $rows[] = [$row['employee_no'], $row['name'], ...array_values($row['months']), $row['earned'], ...array_values($row['accrued']),
                ...($hasPayroll ? [...array_map(fn ($v) => (float) $v, array_values($row['paid'])), (float) $row['tax'], (float) $row['net']] : [])];
        }
        $totals = $this->report['totals'];
        $rows[] = ['TOTAL', count($this->report['rows']).' employees', ...array_values($totals['months']), $totals['earned'], ...array_values($totals['accrued']),
            ...($hasPayroll ? [...array_values($totals['paid']), $totals['tax'], $totals['net']] : [])];

        return $rows;
    }

    public function title(): string
    {
        return "13th month {$this->report['year']}";
    }

    public function styles(Worksheet $sheet): array
    {
        $last = self::HEADER_ROW + count($this->report['rows']) + 1;
        $lastColumn = Coordinate::stringFromColumnIndex(ThirteenthMonthReportService::hasPayroll($this->report) ? 21 : 17);
        $sheet->getStyle('C'.(self::HEADER_ROW + 1).":{$lastColumn}{$last}")->getNumberFormat()->setFormatCode('#,##0.00');
        $sheet->freezePane('C'.(self::HEADER_ROW + 1));

        return [1 => ['font' => ['bold' => true, 'size' => 13]], self::HEADER_ROW => ['font' => ['bold' => true]], $last => ['font' => ['bold' => true]]];
    }
}
