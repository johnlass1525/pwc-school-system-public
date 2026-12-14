<?php

namespace App\Filament\Widgets;

use App\Modules\Accounting\Filament\Pages\Receivables\StudentsWithBalances;
use App\Modules\Accounting\Services\ReceivablesService;
use App\Services\DashboardService;
use Filament\Widgets\Widget;

/** The largest overdue (else largest) balances of this school year, to follow up; for users who see Students with Balances. */
class BalancesFollowUpWidget extends Widget
{
    protected static ?int $sort = 3;

    protected string $view = 'filament.widgets.balances-follow-up';

    public static function canView(): bool
    {
        return AccountingStatsWidget::canSeeFigures() && StudentsWithBalances::canAccess();
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $year = app(DashboardService::class)->schoolYear();
        $accounts = $year ? app(ReceivablesService::class)->schoolYearAccounts($year->id)->where('balance', '>', 0) : collect();

        return [
            'accounts' => $accounts->sortBy(fn (array $a) => [-$a['overdue'], -$a['balance']])->take(6)->values(),
            'url' => StudentsWithBalances::getUrl(),
        ];
    }
}
