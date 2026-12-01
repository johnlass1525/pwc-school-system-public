<?php

namespace App\Modules\Students\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Regular students follow the block of their year level; irregular students choose subjects. */
enum Regularity: string implements HasColor, HasLabel
{
    case Regular = 'regular';
    case Irregular = 'irregular';

    public function getLabel(): string
    {
        return ucfirst($this->value);
    }

    public function getColor(): string
    {
        return $this === self::Regular ? 'success' : 'warning';
    }
}
