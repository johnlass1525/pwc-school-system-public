<?php

namespace App\Modules\HR\Enums;

use Filament\Support\Contracts\HasLabel;

enum EdtrScheduleType: string implements HasLabel
{
    case Regular = 'regular';
    case Fixed = 'fixed';
    case Flexible = 'flexible';
    case NonDtr = 'non_dtr';

    public function getLabel(): string
    {
        return match ($this) {
            self::Regular => 'Regular working hours',
            self::Fixed => 'Specify working hours',
            self::Flexible => 'Flexible working hours',
            self::NonDtr => 'Non-DTR employee',
        };
    }
}
