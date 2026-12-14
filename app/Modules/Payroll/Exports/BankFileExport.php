<?php

namespace App\Modules\Payroll\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

/**
 * Bank payroll credits (generic upload layout): account no., employee no., names and amount, one row per employee,
 * no total row. Account numbers stay text so leading zeros are kept.
 */
class BankFileExport extends DefaultValueBinder implements FromCollection, ShouldAutoSize, WithColumnFormatting, WithCustomValueBinder, WithHeadings, WithTitle
{
    /** @param  Collection<int, array<string, mixed>>  $credits */
    public function __construct(private Collection $credits) {}

    public function collection(): Collection
    {
        return $this->credits->values()->map(fn (array $c, int $i) => [
            $i + 1, $c['account_no'], $c['employee_no'], self::safe($c['last_name']), self::safe($c['first_name']), self::safe($c['middle_name']), $c['amount'],
        ]);
    }

    public function headings(): array
    {
        return ['No.', 'Account no.', 'Employee no.', 'Last name', 'First name', 'Middle name', 'Amount'];
    }

    public function title(): string
    {
        return 'Payroll credits';
    }

    public function columnFormats(): array
    {
        return ['B' => NumberFormat::FORMAT_TEXT, 'C' => NumberFormat::FORMAT_TEXT, 'G' => '0.00'];
    }

    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (in_array($cell->getColumn(), ['B', 'C'], true) && $cell->getRow() > 1) {
            $cell->setValueExplicit((string) $value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }

    /** Keeps a name from being read as a spreadsheet formula. */
    private static function safe(string $value): string
    {
        return preg_match('/^[=+\-@]/', $value) ? "'".$value : $value;
    }
}
