<?php

namespace App\Modules\Registrar\Filament\Pages\Statistics;

use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Services\EnrollmentStatisticsService;

/** Statistics > Subjects Schedule: every class with its schedule, room, instructor and students against capacity. */
class SubjectsSchedule extends StatisticsPage
{
    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Subjects Schedule';

    protected static ?string $title = 'Subjects schedule';

    protected static ?string $slug = 'statistics/subjects-schedule';

    protected bool $printLandscape = true;

    protected function statisticsView(): string
    {
        return 'subjects-schedule';
    }

    protected function statistics(EnrollmentStatisticsService $service, int $schoolYearId, ?TermType $semester): array
    {
        return ['rows' => $service->subjectSchedules($schoolYearId, $semester)];
    }
}
