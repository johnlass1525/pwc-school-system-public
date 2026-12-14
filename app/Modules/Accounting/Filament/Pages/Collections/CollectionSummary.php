<?php

namespace App\Modules\Accounting\Filament\Pages\Collections;

use App\Modules\Accounting\Services\CollectionReportService;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Support\Icons\Heroicon;

/** Collections > Collection Summary: valid ORs of a period by day, month, cashier or payment method. */
class CollectionSummary extends CollectionsPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static ?int $navigationSort = 10;

    protected static ?string $navigationLabel = 'Collection Summary';

    protected static ?string $title = 'Collection Summary';

    protected static ?string $slug = 'collections/summary';

    public function mount(): void
    {
        $this->form->fill(['from' => today()->startOfYear()->toDateString(), 'to' => today()->toDateString(), 'cashier_id' => null, 'group_by' => 'month']);
    }

    protected function extraFields(): array
    {
        return [Select::make('group_by')->label('Group by')->options(CollectionReportService::GROUPS)->required()->selectablePlaceholder(false)->live()];
    }

    protected function reportView(): string
    {
        return 'accounting::collections.summary';
    }

    protected function printRoute(): string
    {
        return 'collection-documents.summary';
    }

    protected function reportData(CollectionReportService $collections, array $filters): array
    {
        return $collections->summary($filters);
    }
}
