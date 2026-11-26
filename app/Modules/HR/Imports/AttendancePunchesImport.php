<?php

namespace App\Modules\HR\Imports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/**
 * Reads a time-clock export as rows keyed by slugged header ("Date/Time" → date_time, "AC-No." → ac_no).
 * Parsing happens in AttendanceService::import().
 */
class AttendancePunchesImport implements ToCollection, WithHeadingRow
{
    public function collection(Collection $rows): void
    {
        // Rows are returned through Excel::toCollection().
    }
}
