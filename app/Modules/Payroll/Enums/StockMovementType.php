<?php

namespace App\Modules\Payroll\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum StockMovementType: string implements HasColor, HasLabel
{
    case Receipt = 'receipt';
    case Issue = 'issue';
    case AdjustmentIn = 'adjustment_in';
    case AdjustmentOut = 'adjustment_out';

    public function getLabel(): string
    {
        return match ($this) {
            self::Receipt => 'Receipt',
            self::Issue => 'Issue',
            self::AdjustmentIn => 'Increase adjustment',
            self::AdjustmentOut => 'Decrease adjustment',
        };
    }

    public function getColor(): string
    {
        return $this->addsStock() ? 'success' : 'warning';
    }

    public function addsStock(): bool
    {
        return in_array($this, [self::Receipt, self::AdjustmentIn], true);
    }

    public function requiresNote(): bool
    {
        return in_array($this, [self::AdjustmentIn, self::AdjustmentOut], true);
    }
}
