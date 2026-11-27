<?php

namespace App\Filament\Widgets;

use App\Modules\Registrar\Filament\Pages\ClassPrograms;
use App\Modules\Registrar\Filament\Resources\DocumentIssuances\DocumentIssuanceResource;
use App\Modules\Registrar\Filament\Resources\Enrollments\EnrollmentResource;
use App\Modules\Registrar\Filament\Resources\Sections\SectionResource;
use App\Modules\Students\Filament\Resources\Students\StudentResource;
use App\Services\DashboardService;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Students and enrollment at a glance; only the cards for pages the user can open. */
class RegistrarStatsWidget extends StatsOverviewWidget
{
    protected static ?int $sort = 0;

    protected ?string $heading = 'Students & enrollment';

    public static function canView(): bool
    {
        return EnrollmentResource::canAccess() || StudentResource::canAccess() || SectionResource::canAccess() || ClassPrograms::canAccess();
    }

    protected function getColumns(): int
    {
        return 3;
    }

    protected function getStats(): array
    {
        $service = app(DashboardService::class);
        $c = $service->registrarCounts();
        $term = $service->currentTerm();

        return array_values(array_filter([
            EnrollmentResource::canAccess() ? Stat::make('Enrolled now', number_format($c['enrolled']))
                ->description($term ? 'This school year · '.$term->type->getLabel() : 'Set a current school year')
                ->descriptionIcon(Heroicon::OutlinedClipboardDocumentCheck)
                ->chart($service->enrollmentsLast7Days())
                ->color('primary')
                ->url(EnrollmentResource::getUrl('index')) : null,
            StudentResource::canAccess() ? Stat::make('Active students', number_format($c['active_students']))
                ->description($c['new_this_month'].' new this month')
                ->descriptionIcon(Heroicon::OutlinedUserPlus)
                ->color('success')
                ->url(StudentResource::getUrl('index')) : null,
            EnrollmentResource::canAccess() ? Stat::make('Irregular loads', number_format($c['irregular']))
                ->description('Students choosing their own subjects')
                ->descriptionIcon(Heroicon::OutlinedAdjustmentsHorizontal)
                ->color('warning') : null,
            SectionResource::canAccess() ? Stat::make('Sections', number_format($c['sections']))
                ->description('This school year')
                ->descriptionIcon(Heroicon::OutlinedRectangleGroup)
                ->color('info')
                ->url(SectionResource::getUrl('index')) : null,
            ClassPrograms::canAccess() ? Stat::make('Class schedules', number_format($c['schedules']))
                ->description('This semester')
                ->descriptionIcon(Heroicon::OutlinedCalendarDays)
                ->color('info')
                ->url(ClassPrograms::getUrl()) : null,
            DocumentIssuanceResource::canAccess() ? Stat::make('Documents issued', number_format($c['documents_this_month']))
                ->description('This month (TOR, COE, good moral)')
                ->descriptionIcon(Heroicon::OutlinedDocumentText)
                ->color('gray')
                ->url(DocumentIssuanceResource::getUrl('index')) : null,
        ]));
    }
}
