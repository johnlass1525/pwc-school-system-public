<?php

namespace App\Modules\Accounting\Filament\Pages\Receivables;

use App\Modules\Accounting\Services\ReceivablesService;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Support\Icons\Heroicon;

/** Receivables > Receivables Summary: assessed, discounts, charges, paid, balance and aging per group. */
class ReceivablesSummary extends ReceivablesPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartPie;

    protected static ?int $navigationSort = 10;

    protected static ?string $navigationLabel = 'Receivables Summary';

    protected static ?string $title = 'Receivables Summary';

    protected static ?string $slug = 'receivables/summary';

    protected function defaults(): array
    {
        return ['group_by' => 'department'];
    }

    protected function extraFields(): array
    {
        return [Select::make('group_by')->label('Group by')->options(ReceivablesService::GROUPS)->required()->selectablePlaceholder(false)->live()];
    }

    protected function reportView(): string
    {
        return 'accounting::receivables.summary';
    }

    protected function printRoute(): string
    {
        return 'receivables-documents.summary';
    }

    protected function reportData(ReceivablesService $receivables): array
    {
        return ReceivablesService::summaryReport($this->filters());
    }
}
