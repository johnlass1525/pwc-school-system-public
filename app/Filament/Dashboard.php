<?php

namespace App\Filament;

use App\Filament\Widgets\EnrollmentByDepartmentChart;
use App\Filament\Widgets\EnrollmentTrendChart;
use App\Filament\Widgets\HrStatsWidget;
use App\Filament\Widgets\PendingLeaveWidget;
use App\Filament\Widgets\RecentEnrollmentsWidget;
use App\Filament\Widgets\RegistrarStatsWidget;
use App\Filament\Widgets\WelcomeWidget;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Support\Icons\Heroicon;

/**
 * Home page: greeting + shortcuts, then student/enrollment and staff figures.
 * Each widget only shows for users who can open the pages it is about (PageAccess).
 */
class Dashboard extends BaseDashboard
{
    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedHome;

    protected static ?int $navigationSort = -100;

    public function getWidgets(): array
    {
        return [
            WelcomeWidget::class,
            RegistrarStatsWidget::class,
            EnrollmentByDepartmentChart::class,
            EnrollmentTrendChart::class,
            RecentEnrollmentsWidget::class,
            HrStatsWidget::class,
            PendingLeaveWidget::class,
        ];
    }

    public function getColumns(): int|array
    {
        return ['default' => 1, 'md' => 2];
    }
}
