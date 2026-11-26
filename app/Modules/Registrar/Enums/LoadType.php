<?php

namespace App\Modules\Registrar\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Block section: all curriculum subjects of the year level and semester are enrolled.
 * Irregular: the student enrolls only the subjects chosen (e.g. back subjects, lighter load).
 */
enum LoadType: string implements HasColor, HasLabel
{
    case Block = 'block';
    case Irregular = 'irregular';

    public function getLabel(): string
    {
        return match ($this) {
            self::Block => 'Block section',
            self::Irregular => 'Irregular',
        };
    }

    public function getColor(): string
    {
        return $this === self::Block ? 'info' : 'warning';
    }
}
