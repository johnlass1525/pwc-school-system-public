<?php

namespace App\Modules\Registrar\Filament\Pages\Statistics;

use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Services\EnrollmentStatisticsService;

/** Statistics > Enrollees: enrolled students in total, by department and by how they entered the school. */
class Enrollees extends StatisticsPage
{
    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Enrollees';

    protected static ?string $title = 'Enrollees';

    protected static ?string $slug = 'statistics/enrollees';

    protected function statisticsView(): string
    {
        return 'enrollees';
    }

    protected function statistics(EnrollmentStatisticsService $service, int $schoolYearId, ?TermType $semester): array
    {
        return ['stats' => $service->enrollees($schoolYearId, $semester)];
    }
}
