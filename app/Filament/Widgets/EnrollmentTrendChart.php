<?php

namespace App\Filament\Widgets;

use App\Modules\Registrar\Filament\Resources\Enrollments\EnrollmentResource;
use App\Services\DashboardService;
use App\Support\SchoolTheme;
use Filament\Widgets\ChartWidget;

class EnrollmentTrendChart extends ChartWidget
{
    protected static ?int $sort = 2;

    protected ?string $heading = 'Enrollments per month';

    protected ?string $maxHeight = '230px';

    public ?string $filter = '6';

    public static function canView(): bool
    {
        return EnrollmentResource::canAccess();
    }

    protected function getFilters(): ?array
    {
        return ['6' => 'Last 6 months', '12' => 'Last 12 months'];
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getData(): array
    {
        $data = app(DashboardService::class)->enrollmentsPerMonth((int) ($this->filter ?: 6));

        return [
            'datasets' => [[
                'label' => 'Enrollments',
                'data' => array_values($data),
                'backgroundColor' => app(SchoolTheme::class)->shade(600),
                'borderRadius' => 4,
                'maxBarThickness' => 28,
            ]],
            'labels' => array_keys($data),
        ];
    }

    protected function getOptions(): array
    {
        return [
            'plugins' => ['legend' => ['display' => false]],
            'scales' => ['y' => ['beginAtZero' => true, 'ticks' => ['precision' => 0]], 'x' => ['grid' => ['display' => false]]],
        ];
    }
}
