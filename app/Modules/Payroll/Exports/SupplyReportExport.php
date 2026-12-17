<?php

namespace App\Modules\Payroll\Exports;

use App\Models\User;
use App\Modules\Payroll\Enums\SupplyReport;
use App\Modules\Payroll\Services\SupplyReportService;
use App\Modules\Payroll\Services\SupplyReportTotals;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class SupplyReportExport extends DefaultValueBinder implements FromQuery, WithColumnFormatting, WithCustomValueBinder, WithEvents, WithHeadings, WithMapping, WithStrictNullComparison, WithStyles
{
    private const CURRENCY_FORMAT = '"₱"#,##0.00';

    /** @var array<string, string|Closure> */
    private array $fields;

    private ?int $currencyIndex;

    /** @param array<string, mixed> $filters */
    public function __construct(
        private SupplyReportService $reports,
        private SupplyReport $report,
        private array $filters,
        private User $actor,
    ) {
        $this->fields = $this->reports->fields($this->report);
        $currencyIndex = array_search($this->report->currencyColumn(), $this->headings(), true);
        $this->currencyIndex = $currencyIndex === false ? null : $currencyIndex;
    }

    public function query(): Builder
    {
        return $this->reports->query($this->report, $this->filters, $this->actor);
    }

    /** @return list<string> */
    public function headings(): array
    {
        return array_keys($this->fields);
    }

    /** @param Model $record */
    public function map($record): array
    {
        $row = array_values($this->reports->row($record, $this->fields));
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
        return [
            AfterSheet::class => fn (AfterSheet $event) => $this->appendTotals($event->sheet->getDelegate()),
        ];
    }

    private function appendTotals(Worksheet $sheet): void
    {
        $totals = app(SupplyReportTotals::class)->calculate($this->report, $this->query());
        $title = $sheet->getHighestDataRow() + 2;
        $header = $title + 1;
        $sheet->mergeCells("A{$title}:C{$title}");
        $sheet->setCellValue("A{$title}", 'Totals for filtered results');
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
            $width = in_array($heading, ['Items', 'Items received', 'Received / ordered', 'Purpose', 'Notes'], true) ? 36 : 19;
            $sheet->getColumnDimensionByColumn($index + 1)->setWidth($width);
        }
        $sheet->freezePane('A2');
        $sheet->setAutoFilter($range);

        return [1 => ['font' => ['bold' => true]]];
    }
}
