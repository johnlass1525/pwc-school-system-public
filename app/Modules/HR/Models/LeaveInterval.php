<?php

namespace App\Modules\HR\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

class LeaveInterval extends Model implements AuditableContract
{
    use Auditable;

    private const CURRENT = 1;

    private const START_MONTH = 6;

    protected $fillable = ['id', 'year'];

    public static function currentYear(): int
    {
        $year = self::yearFor(today());

        return (int) (static::query()->whereKey(self::CURRENT)
            ->where('updated_at', '>=', self::startsOn($year))->value('year') ?? $year);
    }

    public static function yearFor(Carbon $date): int
    {
        return $date->month < self::START_MONTH ? $date->year - 1 : $date->year;
    }

    public static function startsOn(int $year): Carbon
    {
        return Carbon::createMidnightDate($year, self::START_MONTH, 1);
    }

    public static function label(int $year): string
    {
        return $year.'–'.($year + 1);
    }

    public static function start(int $year): void
    {
        static::query()->updateOrCreate(['id' => self::CURRENT], ['year' => $year])->touch();
    }
}
