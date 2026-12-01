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

    /** Not from a public school (the regular Senior High lists, when the "(Public)" list differs). */
    case NotPublicSchool = 'private_school';

    public function getLabel(): string
    {
        return match ($this) {
            self::New => 'Only new enrollees',
            self::Old => 'Only old students',
            self::Returnee => 'Only returnees',
            self::PublicSchool => 'Only students from a public school (SHS voucher)',
            self::NotPublicSchool => 'Only students not from a public school',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::New => 'New',
            self::Old => 'Old',
            self::Returnee => 'Returnee',
            self::PublicSchool => 'Public',
            self::NotPublicSchool => 'Not public',
        };
    }
}
