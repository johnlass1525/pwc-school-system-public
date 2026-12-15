<?php

namespace App\Modules\Payroll\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Pay History in Excel: by employee, one row per employee and payroll with each earning and deduction as a column; by
 * item, one row per employee with each payroll as a column. Amounts are numbers; by employee a bold Total row after
 * each employee's rows; a TOTAL row at the bottom.
 */
class PayHistoryExport implements FromArray, ShouldAutoSize, WithStyles, WithTitle
{
    private const HEADER_ROW = 3;

    /** @var list<list<mixed>> */
    private array $rows;

    private int $firstAmountColumn;

    /** @var list<int> sheet rows of the per-employee totals */
    private array $subtotalRows = [];

    /** @param  array<string, mixed>  $report  PayHistoryService byEmployee / byItem */
    public function __construct(private string $view, private array $report)
    {
        $this->rows = $view === 'item' ? $this->itemRows() : $this->employeeRows();
    }

    public function array(): array
    {
        return $this->rows;
    }

    public function title(): string
    {
        return $this->view === 'item' ? 'By item' : 'By employee';
    }

    public function styles(Worksheet $sheet): array
    {
        $last = count($this->rows);
        $lastColumn = Coordinate::stringFromColumnIndex(max(1, ...array_map('count', $this->rows)));
        $sheet->getStyle(Coordinate::stringFromColumnIndex($this->firstAmountColumn).(self::HEADER_ROW + 1).":{$lastColumn}{$last}")
            ->getNumberFormat()->setFormatCode('#,##0.00');
        $sheet->freezePane('A'.(self::HEADER_ROW + 1));

        foreach ($this->subtotalRows as $row) {
            $sheet->getStyle("A{$row}:{$lastColumn}{$row}")->applyFromArray([
                'font' => ['bold' => true],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F2F2F2']],
            ]);
        }

        return [1 => ['font' => ['bold' => true, 'size' => 13]], self::HEADER_ROW => ['font' => ['bold' => true]], $last => ['font' => ['bold' => true]]];
    }

    /** @return list<list<mixed>> */
    private function employeeRows(): array
    {
        $earnings = $this->report['earnings'];
        $deductions = $this->report['deductions'];
        $this->firstAmountColumn = 5;
        $rows = [...$this->heading('By employee'), [
            'Employee no.', 'Employee', 'Payroll', 'Status',
            ...array_map(self::safe(...), $earnings), 'Gross',
            ...array_map(self::safe(...), $deductions), 'Total deductions', 'Net pay',
        ]];
        foreach ($this->report['employees'] as $employee) {
            foreach ($employee['rows'] as $row) {
                $rows[] = [
                    $employee['employee_no'], self::safe($employee['name']), self::safe($row['payroll']), $row['outside'] ? 'Outside payroll' : ($row['draft'] ? 'Draft' : 'Posted'),
                    ...array_map(fn (string $name) => $row['earnings'][$name] ?? null, $earnings), $row['gross'],
                    ...array_map(fn (string $name) => $row['deductions'][$name] ?? null, $deductions), $row['total_deductions'], $row['net'],
                ];
            }
            $own = $employee['totals'];
            $rows[] = [
                $employee['employee_no'], self::safe($employee['name']), 'Total', null,
                ...array_map(fn (string $name) => $own['earnings'][$name] ?? null, $earnings), $own['gross'],
                ...array_map(fn (string $name) => $own['deductions'][$name] ?? null, $deductions), $own['total_deductions'], $own['net'],
            ];
            $this->subtotalRows[] = count($rows);
        }
        $totals = $this->report['totals'];
        $rows[] = [
            'TOTAL', count($this->report['employees']).' employee(s)', null, null,
            ...array_map(fn (string $name) => $totals['earnings'][$name] ?? 0, $earnings), $totals['gross'],
            ...array_map(fn (string $name) => $totals['deductions'][$name] ?? 0, $deductions), $totals['total_deductions'], $totals['net'],
        ];

        return $rows;
    }

    /** @return list<list<mixed>> */
    private function itemRows(): array
    {
        $columns = $this->report['columns'];
        $this->firstAmountColumn = 3;
        $kind = $this->report['kind'] === 'deductions' ? 'Deduction' : 'Earning';
        $rows = [...$this->heading('By item: '.($this->report['item'] ? $kind.': '.self::safe($this->report['item']) : 'no item chosen')),
            ['Employee no.', 'Employee', ...array_values($columns), 'Total']];
        foreach ($this->report['rows'] as $row) {
            $rows[] = [$row['employee_no'], self::safe($row['name']), ...array_map(fn (int|string $key) => $row['amounts'][$key] ?? null, array_keys($columns)), $row['total']];
        }
        $rows[] = ['TOTAL', count($this->report['rows']).' employee(s)', ...array_map(fn (int|string $key) => $this->report['totals'][$key] ?? 0, array_keys($columns)), $this->report['totals']['total']];

        return $rows;
    }

    /** @return list<list<string>> */
    private function heading(string $view): array
    {
        return [
            [config('school.name', config('app.name')).': Pay history (earnings and deductions)'],
            ["{$view} · {$this->report['period']} · posted payroll and drafts"],
        ];
    }

    /** Keeps a name from being read as a spreadsheet formula. */
    private static function safe(string $value): string
    {
        return preg_match('/^[=+\-@]/', $value) ? "'".$value : $value;
    }
}
