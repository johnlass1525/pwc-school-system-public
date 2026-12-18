<?php

namespace App\Modules\Payroll\Exports;

use App\Models\User;
use App\Modules\Payroll\Enums\SupplyReport;
use App\Modules\Payroll\Services\SupplyPeriodReportService;
use App\Modules\Payroll\Services\SupplyReportService;
use App\Modules\Payroll\Services\SupplyReportTotals;
use Closure;
use Generator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Maatwebsite\Excel\Concerns\FromGenerator;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class SupplyReportExport extends DefaultValueBinder implements FromGenerator, WithColumnFormatting, WithCustomValueBinder, WithEvents, WithHeadings, WithMultipleSheets, WithStrictNullComparison, WithStyles
{
    private const CURRENCY_FORMAT = '"₱"#,##0.00';

    /** @var array<string, string|Closure> */
    private array $fields;

    private ?int $currencyIndex;

    /**
     * @var array{
     *     rows: list<array<string, int|string|null>>,
     *     totals: list<array{label: string, unit: ?string, value: int|string}>
     * }|null
     */
    private ?array $periodSummary = null;

    /** @param array<string, mixed> $filters */
    public function __construct(
        private SupplyReportService $reports,
        private SupplyReport $report,
        private array $filters,
        private User $actor,
    ) {
        $this->fields = $this->reports->fields($this->report, $this->filters);
        $currencyIndex = array_search($this->report->currencyColumn(), $this->headings(), true);
        $this->currencyIndex = $currencyIndex === false ? null : $currencyIndex;
    }

    /** @return list<self> */
    public function sheets(): array
    {
        if (! $this->report->isDateRange()) {
            return [$this];
        }

        $groups = $this->reports->dateRangeColumnGroups($this->fields);
        if (count($groups) === 1) {
            return [$this];
        }

        $this->periodSummary = app(SupplyPeriodReportService::class)->summary($this->report, $this->filters, $this->actor);

        return array_map(function (array $fields): self {
            $sheet = clone $this;
            $sheet->fields = $fields;

            return $sheet;
        }, $groups);
    }

    private function query(): Builder
    {
        return $this->reports->query($this->report, $this->filters, $this->actor);
    }

    /** @return list<string> */
    public function headings(): array
    {
        return array_keys($this->fields);
    }

    public function generator(): Generator
    {
        if ($this->report->isSummary()) {
            $this->periodSummary ??= app(SupplyPeriodReportService::class)->summary($this->report, $this->filters, $this->actor);
            foreach ($this->periodSummary['rows'] as $row) {
                yield $this->exportRow($row);
            }

            return;
        }

        foreach ($this->query()->lazy(500) as $record) {
            yield $this->exportRow($record);
        }
    }

    private function exportRow(Model|array $record): array
    {
        $row = array_values($this->reports->row($record, $this->fields));
        if ($this->report->hasMonthColumns()) {
            $numbers = array_map(fn (int|string $value): int|float => is_int($value) ? $value : (float) $value, array_slice($row, 2));

            return [$row[0], $row[1], ...$numbers];
        }

        if ($this->currencyIndex !== null && $row[$this->currencyIndex] !== null) {
            $row[$this->currencyIndex] = (float) $row[$this->currencyIndex];
        }

        return $row;
    }

    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (is_string($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }

    public function columnFormats(): array
    {
        return $this->currencyIndex === null ? [] : [
            Coordinate::stringFromColumnIndex($this->currencyIndex + 1) => self::CURRENCY_FORMAT,
        ];
    }

    public function registerEvents(): array
    {
        return $this->report->hasMonthColumns() ? [] : [
            AfterSheet::class => fn (AfterSheet $event) => $this->appendTotals($event->sheet->getDelegate()),
        ];
    }

    private function appendTotals(Worksheet $sheet): void
    {
        $totals = $this->periodSummary['totals'] ?? app(SupplyReportTotals::class)->calculate($this->report, $this->query());
        $title = $sheet->getHighestDataRow() + 2;
        $header = $title + 1;
        $sheet->mergeCells("A{$title}:C{$title}");
        $sheet->setCellValue("A{$title}", $this->report->totalsTitle($this->filters));
        $sheet->fromArray(['Metric', 'Unit', 'Total'], startCell: "A{$header}");
        $sheet->getStyle("A{$title}:C{$header}")->getFont()->setBold(true);

        foreach ($totals as $index => $total) {
            $row = $header + $index + 1;
            $value = $total['value'];
            $sheet->fromArray([$total['label'], $total['unit'], is_string($value) ? (float) $value : $value],
                startCell: "A{$row}", strictNullComparison: true);
            $sheet->getStyle("A{$row}")->getAlignment()->setWrapText(true);
            if (is_string($value)) {
                $sheet->getStyle("C{$row}")->getNumberFormat()->setFormatCode(self::CURRENCY_FORMAT);
            }
        }
    }

    public function styles(Worksheet $sheet): array
    {
        $lastColumn = Coordinate::stringFromColumnIndex(count($this->fields));
        $range = 'A1:'.$lastColumn.$sheet->getHighestRow();
        $sheet->getStyle($range)->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
        foreach ($this->headings() as $index => $heading) {
            $width = in_array($heading, ['Items', 'Items received', 'Received / ordered', 'Purpose', 'Notes', 'Metric'], true) ? 36 : 19;
            $sheet->getColumnDimensionByColumn($index + 1)->setWidth($width);
        }
        $sheet->freezePane('A2');
        $sheet->setAutoFilter($range);

        if ($this->report->hasMonthColumns()) {
            $this->styleMonthColumns($sheet, $lastColumn, $range);
        }

        return [1 => ['font' => ['bold' => true]]];
    }

    private function styleMonthColumns(Worksheet $sheet, string $lastColumn, string $range): void
    {
        $sheet->freezePane('C2');
        $sheet->getColumnDimension('B')->setWidth(11);
        if ($this->report->isDateRange()) {
            $months = array_slice($this->headings(), 2, -1);
            $sheet->setTitle(implode(' – ', array_unique([$months[0], end($months)])));
        }
        foreach (range(1, count($this->fields) - 3) as $month) {
            $sheet->getColumnDimensionByColumn($month + 2)->setWidth(13);
        }
        $sheet->getColumnDimension($lastColumn)->setWidth(16);
        $sheet->getStyle("{$lastColumn}1:{$lastColumn}".$sheet->getHighestDataRow())->getFont()->setBold(true);
        $totalKey = $this->report->periodTotalKey();
        foreach ($this->periodSummary['rows'] as $index => $row) {
            $number = $index + 2;
            $sheet->getStyle("C{$number}:{$lastColumn}{$number}")->getNumberFormat()
                ->setFormatCode(is_string($row[$totalKey]) ? '#,##0.00' : '#,##0');
        }

        $sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)
            ->setFitToWidth(1)->setFitToHeight(0)->setPrintArea($range)->setRowsToRepeatAtTopByStartAndEnd(1, 1);
    }
}
