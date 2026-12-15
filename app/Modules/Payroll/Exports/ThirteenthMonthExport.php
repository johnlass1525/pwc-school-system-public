<?php

namespace App\Modules\Payroll\Exports;

use App\Modules\Payroll\Services\ThirteenthMonthReportService;
use Illuminate\Support\Carbon;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** 13th Month Pay report in Excel: one row per employee, amounts as numbers, a bold TOTAL row. */
class ThirteenthMonthExport implements FromArray, ShouldAutoSize, WithStyles, WithTitle
{
    private const HEADER_ROW = 3;

    /** @param  array<string, mixed>  $report  ThirteenthMonthReportService::report() */
    public function __construct(private array $report) {}

    public function array(): array
    {
        $hasRun = $this->report['run'] !== null;
        $months = array_map(fn (int $m) => Carbon::create(2000, $m, 1)->format('M'), range(1, 12));
        $rows = [
            ["13th Month Pay {$this->report['year']}"],
            [ThirteenthMonthReportService::basis($this->report)],
            ['Employee no.', 'Employee', ...$months, 'Basic earned', '13th month accrued', ...($hasRun ? ['13th month pay', 'Tax', 'Net'] : [])],
        ];
        foreach ($this->report['rows'] as $row) {
            $rows[] = [$row['employee_no'], $row['name'], ...array_values($row['months']), $row['earned'], $row['accrued'],
                ...($hasRun ? [(float) $row['thirteenth'], (float) $row['tax'], (float) $row['net']] : [])];
        }
        $totals = $this->report['totals'];
        $rows[] = ['TOTAL', count($this->report['rows']).' employees', ...array_values($totals['months']), $totals['earned'], $totals['accrued'],
            ...($hasRun ? [$totals['thirteenth'], $totals['tax'], $totals['net']] : [])];

        return $rows;
    }

    public function title(): string
    {
        return "13th month {$this->report['year']}";
    }

    public function styles(Worksheet $sheet): array
    {
        $last = self::HEADER_ROW + count($this->report['rows']) + 1;
        $lastColumn = Coordinate::stringFromColumnIndex($this->report['run'] !== null ? 19 : 16);
        $sheet->getStyle('C'.(self::HEADER_ROW + 1).":{$lastColumn}{$last}")->getNumberFormat()->setFormatCode('#,##0.00');
        $sheet->freezePane('C'.(self::HEADER_ROW + 1));

        return [1 => ['font' => ['bold' => true, 'size' => 13]], self::HEADER_ROW => ['font' => ['bold' => true]], $last => ['font' => ['bold' => true]]];
    }
}
