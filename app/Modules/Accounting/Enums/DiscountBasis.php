<?php

namespace App\Modules\Accounting\Enums;

use Filament\Support\Contracts\HasLabel;

/** What a discount / scholarship is taken of ("Discount on" in the old system). */
enum DiscountBasis: string implements HasLabel
{
    case Tuition = 'tuition';
    case TuitionAndMisc = 'tuition_misc';
    case TuitionMiscAndOther = 'tuition_misc_other';
    case Misc = 'misc';

    public function getLabel(): string
    {
        return match ($this) {
            self::Tuition => 'Tuition fee',
            self::TuitionAndMisc => 'Tuition + misc fee',
            self::TuitionMiscAndOther => 'Tuition + misc + other charges',
            self::Misc => 'Misc fee',
        };
    }
}
