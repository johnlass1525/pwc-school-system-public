<?php

namespace App\Filament\Widgets;

use App\Modules\Accounting\Filament\Pages\Collections\CollectionSummary;
use App\Modules\Accounting\Services\CollectionReportService;
use App\Support\SchoolTheme;
use Filament\Widgets\ChartWidget;

/** Valid collections per month (bar chart), for users who can open the Collection Summary. */
class CollectionsTrendChart extends ChartWidget
{
    protected static ?int $sort = 2;

    protected ?string $heading = 'Collections per month';

    protected ?string $maxHeight = '230px';

    public ?string $filter = '6';

    public static function canView(): bool
    {
        return AccountingStatsWidget::canSeeFigures() && CollectionSummary::canAccess();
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
        $data = app(CollectionReportService::class)->perMonth((int) ($this->filter ?: 6));

        return [
            'datasets' => [[
                'label' => 'Collections (PHP)',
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
            'scales' => ['y' => ['beginAtZero' => true], 'x' => ['grid' => ['display' => false]]],
        ];
    }
}
