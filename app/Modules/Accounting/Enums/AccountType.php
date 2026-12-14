<?php

namespace App\Modules\Accounting\Enums;

use Filament\Support\Contracts\HasLabel;

/** Chart of accounts types, in statement order. Assets and expenses are debit accounts; the others credit. */
enum AccountType: string implements HasLabel
{
    case Asset = 'asset';
    case Liability = 'liability';
    case Equity = 'equity';
    case Revenue = 'revenue';
    case Expense = 'expense';

    public function getLabel(): string
    {
        return match ($this) {
            self::Asset => 'Asset',
            self::Liability => 'Liability',
            self::Equity => 'Equity',
            self::Revenue => 'Revenue',
            self::Expense => 'Expense',
        };
    }

    /** Normal balance side, before a contra account flips it. */
    public function isDebitNormal(): bool
    {
        return in_array($this, [self::Asset, self::Expense], true);
    }

    /** Account code range start, for the chart's default numbering. */
    public function codePrefix(): string
    {
        return match ($this) {
            self::Asset => '1', self::Liability => '2', self::Equity => '3', self::Revenue => '4', self::Expense => '5',
        };
    }
}
