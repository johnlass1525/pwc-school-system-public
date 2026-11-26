<?php

namespace App\Modules\HR\Enums;

use Filament\Support\Contracts\HasLabel;

enum PayBasis: string implements HasLabel
{
    case Monthly = 'monthly';
    case Daily = 'daily';
    case Hourly = 'hourly';

    public function getLabel(): string
    {
        return ucfirst($this->value);
    }
}
