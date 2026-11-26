<?php

namespace App\Modules\HR\Enums;

use Filament\Support\Contracts\HasLabel;

enum CivilStatus: string implements HasLabel
{
    case Single = 'single';
    case Married = 'married';
    case Widowed = 'widowed';
    case Separated = 'separated';

    public function getLabel(): string
    {
        return ucfirst($this->value);
    }
}
