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
    case Withdrawn = 'withdrawn';

    public function getLabel(): string
    {
        return match ($this) {
            self::Incomplete => 'INC',
            self::Dropped => 'DRP',
            self::Withdrawn => 'W',
            default => ucfirst($this->value),
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Passed => 'success',
            self::Failed => 'danger',
            self::Incomplete => 'warning',
            self::Dropped, self::Withdrawn => 'gray',
        };
    }

    /** Dropped (DRP) or withdrawn (W): not part of the load, not graded, not in averages. */
    public function isDropped(): bool
    {
        return $this === self::Dropped || $this === self::Withdrawn;
    }

    /** @return array<int, self> */
    public static function dropped(): array
    {
        return [self::Dropped, self::Withdrawn];
    }
}
