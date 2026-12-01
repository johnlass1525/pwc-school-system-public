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

    /** From a public school (Senior High "(Public)" tuition, SHS voucher). */
    case PublicSchool = 'public_school';

    /** From a private school (the regular Senior High lists; the "(Public)" lists are for public school students). */
    case NotPublicSchool = 'private_school';

    public function getLabel(): string
    {
        return match ($this) {
            self::New => 'Only new enrollees',
            self::Old => 'Only old students',
            self::Returnee => 'Only returnees',
            self::PublicSchool => 'Only public school students (SHS voucher)',
            self::NotPublicSchool => 'Only private school students',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::New => 'New',
            self::Old => 'Old',
            self::Returnee => 'Returnee',
            self::PublicSchool => 'Public',
            self::NotPublicSchool => 'Private',
        };
    }
}
