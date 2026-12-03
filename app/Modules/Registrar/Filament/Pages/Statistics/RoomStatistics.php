<?php

namespace App\Modules\Registrar\Filament\Pages\Statistics;

use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Services\EnrollmentStatisticsService;

/** Statistics > Rooms: classes held in each room, hours a week, days used and capacity. */
class RoomStatistics extends StatisticsPage
{
    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'Rooms';

    protected static ?string $title = 'Room statistics';

    protected static ?string $slug = 'statistics/rooms';

    protected function statisticsView(): string
    {
        return 'rooms';
    }

    protected function statistics(EnrollmentStatisticsService $service, int $schoolYearId, ?TermType $semester): array
    {
        return ['rows' => $service->rooms($schoolYearId, $semester)];
    }
}
