<?php

namespace App\Modules\Accounting\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Fee maintenance tabs, as in the school's old system. */
enum FeeCategory: string implements HasColor, HasLabel
{
    case Tuition = 'tuition';
    case Miscellaneous = 'miscellaneous';
    case OtherCharge = 'other_charge';
    case OtherSchoolFee = 'other_school_fee';
    case SchoolFacilities = 'school_facilities';

    public function getLabel(): string
    {
        return match ($this) {
            self::Tuition => 'Tuition fees',
            self::Miscellaneous => 'Miscellaneous fees',
            self::OtherCharge => 'Other charges',
            self::OtherSchoolFee => 'Other school fees',
            self::SchoolFacilities => 'School facilities fees',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Tuition => 'primary',
            self::Miscellaneous => 'info',
            self::OtherCharge => 'warning',
            self::OtherSchoolFee => 'success',
            self::SchoolFacilities => 'gray',
        };
    }
}
