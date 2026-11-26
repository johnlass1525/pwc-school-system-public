<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Issues the next number of a named per-year sequence, safely under concurrency.
 *
 *   NumberSequence::next('employee', 2026) // 1, 2, 3 ...
 */
class NumberSequence
{
    public static function next(string $name, ?int $year = null): int
    {
        $year ??= (int) now()->format('Y');

        return DB::transaction(function () use ($name, $year) {
            DB::table('number_sequences')->insertOrIgnore([
                'name' => $name, 'year' => $year, 'last_number' => 0, 'created_at' => now(), 'updated_at' => now(),
            ]);

            $row = DB::table('number_sequences')->where(['name' => $name, 'year' => $year])->lockForUpdate()->first();
            $next = $row->last_number + 1;

            DB::table('number_sequences')->where('id', $row->id)->update(['last_number' => $next, 'updated_at' => now()]);

            return $next;
        });
    }
}
