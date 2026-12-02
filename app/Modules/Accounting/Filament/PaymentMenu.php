<?php

namespace App\Modules\Accounting\Filament;

use Filament\Navigation\NavigationItem;
use Filament\Support\Icons\Heroicon;

/**
 * Fees & Assessment > Payment: a menu with its pages listed under it, like the old system's PAYMENT tree
 * (Assessed Fees (Enrollment), Installment Fees, Check Payment Mgmt, Credit Card/E-Pay Mgmt, Other School Fees,
 * Fee Adjustments, Modifications, Cancel OR, Re-print OR, Re-print Student Assessment). Each page under it adds the parent to its own navigation
 * items, so the menu shows whenever the user can open at least one of them; Filament keeps one parent and drops
 * the copies.
 */
final class PaymentMenu
{
    public const LABEL = 'Payment';

    public const GROUP = 'Fees & Assessment';

    /** Order under Payment, as on the old system's menu. */
    public const SORT = [
        'assessed_fees' => 1,
        'installment_fees' => 2,
        'check_payments' => 3,
        'card_payments' => 4,
        'other_school_fees' => 7,
        'fee_adjustments' => 10,
        'modifications' => 12,
        'cancel_or' => 13,
        'reprint_or' => 14,
        'reprint_assessment' => 15,
    ];

    public static function parent(): NavigationItem
    {
        // data-sidebar-section: shown as a dropdown (sub module) like Edtr, its pages listed without tree dots.
        return NavigationItem::make(self::LABEL)
            ->group(self::GROUP)
            ->icon(Heroicon::OutlinedBanknotes)
            ->extraAttributes(['data-sidebar-section' => 'payment'])
            ->sort(20);
    }

    /**
     * A menu entry under Payment that opens another page (e.g. official receipts filtered to check payments).
     *
     * @param  \Closure(): bool  $isActive
     */
    public static function link(string $label, string $sortKey, string $url, \Closure $isActive): NavigationItem
    {
        return NavigationItem::make($label)
            ->group(self::GROUP)
            ->parentItem(self::LABEL)
            ->sort(self::SORT[$sortKey])
            ->url($url)
            ->activeWhen($isActive);
    }
}
