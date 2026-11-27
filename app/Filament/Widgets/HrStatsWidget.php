<?php

namespace App\Filament\Widgets;

use App\Modules\HR\Filament\Resources\AttendanceLogs\AttendanceLogResource;
use App\Modules\HR\Filament\Resources\Employees\EmployeeResource;
use App\Modules\HR\Filament\Resources\LeaveRequests\LeaveRequestResource;
use App\Services\DashboardService;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Staff at a glance, for users who can see employees, approve leave or handle attendance. */
class HrStatsWidget extends StatsOverviewWidget
{
    protected static ?int $sort = 10;

    protected ?string $heading = 'Staff today';

    private static function canReviewLeave(): bool
    {
        $user = auth()->user();

        return LeaveRequestResource::canAccess() && (bool) ($user?->can('hr.approve_leave') || $user?->can('hr.view'));
    }

    public static function canView(): bool
    {
        return EmployeeResource::canAccess() || AttendanceLogResource::canAccess() || self::canReviewLeave();
    }

    protected function getColumns(): int
    {
        return 4;
    }

    protected function getStats(): array
    {
        $c = app(DashboardService::class)->hrCounts();
        $leave = self::canReviewLeave();

        return array_values(array_filter([
            EmployeeResource::canAccess() ? Stat::make('Active employees', number_format($c['employees']))
                ->description('Teaching and non-teaching')
                ->descriptionIcon(Heroicon::OutlinedIdentification)
                ->color('primary')
                ->url(EmployeeResource::getUrl('index')) : null,
            $leave ? Stat::make('Leave to review', number_format($c['pending_leave']))
                ->description($c['pending_leave'] ? 'Waiting for approval' : 'Nothing pending')
                ->descriptionIcon(Heroicon::OutlinedInboxStack)
                ->color($c['pending_leave'] ? 'warning' : 'success')
                ->url(LeaveRequestResource::getUrl('index')) : null,
            $leave ? Stat::make('On leave today', number_format($c['on_leave_today']))
                ->description('Approved leave')
                ->descriptionIcon(Heroicon::OutlinedCalendar)
                ->color('gray') : null,
            AttendanceLogResource::canAccess() ? Stat::make('Late today', number_format($c['late_today']))
                ->description($c['attendance_today'].' time records today')
                ->descriptionIcon(Heroicon::OutlinedClock)
                ->color($c['late_today'] ? 'danger' : 'success')
                ->url(AttendanceLogResource::getUrl('index')) : null,
        ]));
    }
}
