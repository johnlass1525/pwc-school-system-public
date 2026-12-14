<?php

namespace App\Modules\Accounting\Imports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/**
 * Reads an old balances file as rows keyed by slugged header ("Student No." → student_no, "S.Y." → s_y).
 * Parsing happens in OldBalanceService::read().
 */
class OldBalancesImport implements ToCollection, WithHeadingRow
{
    public function collection(Collection $rows): void
    {
        // Rows are returned through Excel::toCollection().
    }
}
