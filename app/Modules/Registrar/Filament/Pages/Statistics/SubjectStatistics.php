<?php

namespace App\Modules\Registrar\Filament\Pages\Statistics;

use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Services\EnrollmentStatisticsService;

/** Statistics > Subjects: students taking each subject, dropped, sections offering it, and class size limits. */
class SubjectStatistics extends StatisticsPage
{
    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Subjects';

    protected static ?string $title = 'Subject statistics';

    protected static ?string $slug = 'statistics/subjects';

    protected function statisticsView(): string
    {
        return 'subjects';
    }

    protected function statistics(EnrollmentStatisticsService $service, int $schoolYearId, ?TermType $semester): array
    {
        return ['rows' => $service->subjects($schoolYearId, $semester)];
    }
}
