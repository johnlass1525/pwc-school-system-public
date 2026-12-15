<?php

namespace App\Modules\Payroll\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum AssetStatus: string implements HasColor, HasLabel
{
    case Available = 'available';
    case InUse = 'in_use';
    case UnderRepair = 'under_repair';
    case Retired = 'retired';
    case Lost = 'lost';

    public function getLabel(): string
    {
        return match ($this) {
            self::Available => 'Available',
            self::InUse => 'In use',
            self::UnderRepair => 'Under repair',
            self::Retired => 'Retired',
            self::Lost => 'Lost',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Available => 'success',
            self::InUse => 'info',
            self::UnderRepair => 'warning',
            self::Retired => 'gray',
            self::Lost => 'danger',
        };
    }
}
