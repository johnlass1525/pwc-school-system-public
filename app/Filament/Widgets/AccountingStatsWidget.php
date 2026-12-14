<?php

namespace App\Filament\Widgets;

use App\Modules\Accounting\Filament\Pages\Assessment;
use App\Modules\Accounting\Filament\Pages\Collections\CollectionSummary;
use App\Modules\Accounting\Filament\Pages\DailyCashCollection;
use App\Modules\Accounting\Filament\Pages\Receivables\PromissoryNoteMonitoring;
use App\Modules\Accounting\Filament\Pages\Receivables\ReceivablesSummary;
use App\Modules\Accounting\Filament\Pages\Receivables\StudentsWithBalances;
use App\Modules\Accounting\Models\Payment;
use App\Modules\Accounting\Services\CollectionReportService;
use App\Modules\Accounting\Services\ReceivablesService;
use App\Services\DashboardService;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Collections and receivables at a glance (this school year), for administrators and accounting only; only the cards
 * for pages the user can open:
 * collected today / this month / this school year, receivable balance and % collected, overdue, students not yet
 * assessed, promissory notes due.
 */
class AccountingStatsWidget extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected ?string $heading = 'Collections & receivables';

    /** Roles that see the money figures on the dashboard (collections, receivables): administrators and accounting. */
    public const ROLES = ['super_admin', 'accountant'];

    /** Collection and receivable figures are for administrators and accounting only (not cashiers or the school head). */
    public static function canSeeFigures(): bool
    {
        return (bool) auth()->user()?->hasAnyRole(self::ROLES);
    }

    public static function canView(): bool
    {
        return self::canSeeFigures()
            && (DailyCashCollection::canAccess() || CollectionSummary::canAccess() || ReceivablesSummary::canAccess() || StudentsWithBalances::canAccess());
    }

    protected function getColumns(): int
    {
        return 4;
    }

    protected function getStats(): array
    {
        $dashboard = app(DashboardService::class);
        $collections = app(CollectionReportService::class);
        $year = $dashboard->schoolYear();
        $peso = fn (float $v) => '₱'.number_format($v, 2);
        $today = today()->toDateString();

        $todayOrs = Payment::query()->where('status', 'valid')->whereDate('paid_on', $today)->count();
        $last7 = collect(range(6, 0))->map(fn (int $d) => $collections->summary(['from' => today()->subDays($d)->toDateString(), 'to' => today()->subDays($d)->toDateString()])['total']['total'])->all();

        $receivables = null;
        $notes = collect();
        if ($year && (ReceivablesSummary::canAccess() || StudentsWithBalances::canAccess())) {
            $receivables = app(ReceivablesService::class)->totals(app(ReceivablesService::class)->schoolYearAccounts($year->id));
        }
        if (PromissoryNoteMonitoring::canAccess()) {
            $notes = app(ReceivablesService::class)->promissoryNotes();
        }
        $progress = Assessment::canAccess() ? $dashboard->assessmentProgress() : null;

        return array_values(array_filter([
            DailyCashCollection::canAccess() ? Stat::make('Collected today', $peso($collections->collectedSince($today)))
                ->description($todayOrs.' '.($todayOrs === 1 ? 'OR' : 'ORs').' · last 7 days')
                ->descriptionIcon(Heroicon::OutlinedBanknotes)
                ->chart($last7)
                ->color('success')
                ->url(DailyCashCollection::getUrl()) : null,
            CollectionSummary::canAccess() ? Stat::make('Collected this month', $peso($collections->collectedSince(today()->startOfMonth()->toDateString())))
                ->description(now()->format('F Y'))
                ->descriptionIcon(Heroicon::OutlinedCalendarDays)
                ->color('success')
                ->url(CollectionSummary::getUrl()) : null,
            CollectionSummary::canAccess() && $year?->starts_on ? Stat::make('Collected this school year', $peso($collections->collectedSince($year->starts_on->toDateString())))
                ->description('Since '.$year->starts_on->format('M j, Y'))
                ->descriptionIcon(Heroicon::OutlinedPresentationChartLine)
                ->color('primary')
                ->url(CollectionSummary::getUrl()) : null,
            $receivables && ReceivablesSummary::canAccess() ? Stat::make('Receivable balance', $peso($receivables['balance']))
                ->description(($receivables['collected_percent'] ?? 0).'% of '.$peso($receivables['receivable']).' collected · S.Y. '.$year->name)
                ->descriptionIcon(Heroicon::OutlinedChartPie)
                ->color('warning')
                ->url(ReceivablesSummary::getUrl()) : null,
            $receivables && StudentsWithBalances::canAccess() ? Stat::make('Overdue', $peso($receivables['overdue']))
                ->description($receivables['with_balance'].' of '.$receivables['accounts'].' accounts have a balance')
                ->descriptionIcon(Heroicon::OutlinedExclamationTriangle)
                ->color($receivables['overdue'] > 0 ? 'danger' : 'gray')
                ->url(StudentsWithBalances::getUrl()) : null,
            $progress ? Stat::make('Not yet assessed', number_format(max(0, $progress['enrolled'] - $progress['assessed'])))
                ->description($progress['assessed'].' of '.$progress['enrolled'].' enrolled students assessed')
                ->descriptionIcon(Heroicon::OutlinedCalculator)
                ->color($progress['enrolled'] > $progress['assessed'] ? 'warning' : 'success')
                ->url(Assessment::getUrl()) : null,
            PromissoryNoteMonitoring::canAccess() ? Stat::make('Promissory notes due', (string) $notes->whereIn('status', ['Overdue', 'Due this week'])->count())
                ->description($notes->where('status', 'Overdue')->count().' overdue · '.$notes->where('status', 'Kept')->count().' kept, to settle')
                ->descriptionIcon(Heroicon::OutlinedClock)
                ->color($notes->where('status', 'Overdue')->isNotEmpty() ? 'danger' : 'gray')
                ->url(PromissoryNoteMonitoring::getUrl()) : null,
        ]));
    }
}
