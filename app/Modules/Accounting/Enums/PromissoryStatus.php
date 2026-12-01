<?php

namespace App\Modules\Accounting\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum PromissoryStatus: string implements HasColor, HasLabel
{
    case Active = 'active';
    case Settled = 'settled';
    case Cancelled = 'cancelled';

    public function getLabel(): string
    {
        return ucfirst($this->value);
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Active => 'warning',
            self::Settled => 'success',
            self::Cancelled => 'gray',
        };
    }
}
