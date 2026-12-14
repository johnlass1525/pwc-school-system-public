<?php

namespace App\Modules\Accounting\Filament\Pages\Receivables;

use App\Modules\Accounting\Services\ReceivablesService;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Support\Icons\Heroicon;

/**
 * Receivables > Students with Balances: each account with a balance, its unpaid installments aged by due date
 * (not yet due, 0-30, 31-60, 61-90, over 90 days). A collection list for following up students and parents.
 */
class StudentsWithBalances extends ReceivablesPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedExclamationTriangle;

    protected static ?int $navigationSort = 20;

    protected static ?string $navigationLabel = 'Students with Balances';

    protected static ?string $title = 'Students with Balances (Aging)';

    protected static ?string $slug = 'receivables/students-with-balances';

    protected function defaults(): array
    {
        return ['sort' => 'name', 'all_terms' => false, 'overdue_only' => false];
    }

    protected function extraFields(): array
    {
        return [
            Select::make('sort')->label('Order')->options(ReceivablesService::SORTS)->required()->selectablePlaceholder(false)->live(),
            Toggle::make('all_terms')->label('All semesters (include old accounts)')->live()->inline(false),
            Toggle::make('overdue_only')->label('Overdue only')->live()->inline(false),
        ];
    }

    protected function reportView(): string
    {
        return 'accounting::receivables.balances';
    }

    protected function printRoute(): string
    {
        return 'receivables-documents.balances';
    }

    protected function reportData(ReceivablesService $receivables): array
    {
        return ReceivablesService::balancesReport($this->filters());
    }
}
