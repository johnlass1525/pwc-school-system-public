<?php

namespace App\Modules\Registrar\Enums;

use Filament\Support\Contracts\HasLabel;

enum OfferingType: string implements HasLabel
{
    case Regular = 'regular';
    case Petition = 'petition';
    case Tutorial = 'tutorial';
    case Special = 'special';

    public function getLabel(): string
    {
        return match ($this) {
            self::Regular => 'Regular Subject',
            self::Petition => 'Petitioned Subject',
            self::Tutorial => 'Tutorial',
            self::Special => 'Special Class',
        };
    }
}
