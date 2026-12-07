<?php

namespace App\Filament\Widgets;

use App\Modules\Registrar\Filament\Resources\Enrollments\EnrollmentResource;
use App\Services\DashboardService;
use App\Support\SchoolTheme;
use Filament\Widgets\ChartWidget;

class EnrollmentByDepartmentChart extends ChartWidget
{
    protected static ?int $sort = 1;

    protected ?string $heading = 'Enrolled by department';

    protected ?string $description = 'Current school year';

    protected ?string $maxHeight = '230px';

    public static function canView(): bool
    {
        return EnrollmentResource::canAccess();
    }

    protected function getType(): string
    {
        return 'doughnut';
    }

    protected function getData(): array
    {
        $data = app(DashboardService::class)->enrolledByDepartment();
        $theme = app(SchoolTheme::class);

        return [
            'datasets' => [[
                'label' => 'Enrolled',
                'data' => array_values($data),
                'backgroundColor' => [$theme->shade(300), $theme->accent(), '#a8a29e', $theme->shade(500), $theme->shade(800)],
                'borderWidth' => 0,
            ]],
            'labels' => array_keys($data),
        ];
    }

    protected function getOptions(): array
    {
        return [
            'cutout' => '62%',
            'plugins' => ['legend' => ['position' => 'right', 'labels' => ['boxWidth' => 10, 'font' => ['size' => 11]]]],
            'scales' => ['x' => ['display' => false], 'y' => ['display' => false]],
        ];
    }
}
