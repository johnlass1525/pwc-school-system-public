<?php

namespace App\Modules\Accounting\Enums;

use Filament\Support\Contracts\HasLabel;

/** Which students a fee is charged to (blank = all students). */
enum FeeChargeTo: string implements HasLabel
{
    /** First enrollment in the school (new students, transferees, ...), not returnees. */
    case New = 'new';

    /** Enrolled here in an earlier term. */
    case Old = 'old';

    /** Entry status Returnee. */
    case Returnee = 'returnee';

    public function getLabel(): string
    {
        return match ($this) {
            self::New => 'Only new enrollees',
            self::Old => 'Only old students',
            self::Returnee => 'Only returnees',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::New => 'New',
            self::Old => 'Old',
            self::Returnee => 'Returnee',
        };
    }
}
