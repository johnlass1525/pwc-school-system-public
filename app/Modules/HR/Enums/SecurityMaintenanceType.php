<?php

namespace App\Modules\HR\Enums;

use Filament\Support\Contracts\HasLabel;

enum SecurityMaintenanceType: string implements HasLabel
{
    case Guard = 'guard';
    case Maintenance = 'maintenance';

    public function getLabel(): string
    {
        return match ($this) {
            self::Guard => 'Security Guard',
            self::Maintenance => 'Maintenance',
        };
    }
}
