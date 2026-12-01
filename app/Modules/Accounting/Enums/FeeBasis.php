<?php

namespace App\Modules\Accounting\Enums;

use Filament\Support\Contracts\HasLabel;

/** How a fee's amount is charged. */
enum FeeBasis: string implements HasLabel
{
    case PerUnit = 'per_unit';
    case Fixed = 'fixed';
    case PerSubject = 'per_subject';

    public function getLabel(): string
    {
        return match ($this) {
            self::PerUnit => 'Per unit',
            self::Fixed => 'Fixed amount (per type)',
            self::PerSubject => 'Per subject taken (hands-on)',
        };
    }
}
