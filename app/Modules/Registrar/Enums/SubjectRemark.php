<?php

namespace App\Modules\Registrar\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum SubjectRemark: string implements HasColor, HasLabel
{
    case Passed = 'passed';
    case Failed = 'failed';
    case Incomplete = 'incomplete';
    case Dropped = 'dropped';

    public function getLabel(): string
    {
        return match ($this) {
            self::Incomplete => 'INC',
            self::Dropped => 'DRP',
            default => ucfirst($this->value),
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Passed => 'success',
            self::Failed => 'danger',
            self::Incomplete => 'warning',
            self::Dropped => 'gray',
        };
    }
}
