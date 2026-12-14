<?php

namespace App\Modules\Accounting\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Fee adjustments on a term account. Discounts and scholarships lower the balance; charges and refunds raise it. */
enum AdjustmentType: string implements HasColor, HasLabel
{
    case Discount = 'discount';
    case Scholarship = 'scholarship';
    case Charge = 'charge';
    case Refund = 'refund';
    /** A balance carried over from the old system (Receivables > Old Balances), on an old-record term account. */
    case OldBalance = 'old_balance';

    public function getLabel(): string
    {
        return match ($this) {
            self::Discount => 'Discount',
            self::Scholarship => 'Scholarship / educational plan',
            self::Charge => 'Added charge',
            self::Refund => 'Refund',
            self::OldBalance => 'Old balance (previous system)',
        };
    }

    public function getColor(): string
    {
        return $this->isCredit() ? 'success' : 'warning';
    }

    public function isCredit(): bool
    {
        return in_array($this, [self::Discount, self::Scholarship], true);
    }

    /** @return list<self> the types entered on Fee Adjustments (old balances come from Receivables > Old Balances) */
    public static function manual(): array
    {
        return [self::Discount, self::Scholarship, self::Charge, self::Refund];
    }

    /** Effect on the balance: -1 for credits, +1 for debits. */
    public function sign(): int
    {
        return $this->isCredit() ? -1 : 1;
    }
}
