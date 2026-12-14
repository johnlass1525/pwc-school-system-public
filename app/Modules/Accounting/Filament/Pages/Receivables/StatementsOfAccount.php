<?php

namespace App\Modules\Accounting\Filament\Pages\Receivables;

use App\Modules\Accounting\Services\ReceivablesService;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Support\Icons\Heroicon;

/**
 * Receivables > Statements of Account: the statement for parents (assessment, discounts, payments, balance, old
 * accounts, installments with due dates and the amount due now), one student or all students of the filters.
 */
class StatementsOfAccount extends ReceivablesPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelope;

    protected static ?int $navigationSort = 30;

    protected static ?string $navigationLabel = 'Statements of Account';

    protected static ?string $title = 'Statements of Account';

    protected static ?string $slug = 'receivables/statements';

    protected function defaults(): array
    {
        return ['with_balance' => true, 'student_id' => null];
    }

    protected function printLabel(): string
    {
        return 'Print statements (one page each)';
    }

    protected function extraFields(): array
    {
        return [
            Select::make('student_id')->label('Student')->placeholder('All students')->live()->searchable()
                ->getSearchResultsUsing(fn (string $search) => ReceivablesService::studentOptions($search))
                ->getOptionLabelUsing(fn ($value) => ReceivablesService::studentOptions(null, (int) $value)[(int) $value] ?? null),
            Toggle::make('with_balance')->label('Only students with a balance')->live()->inline(false),
        ];
    }

    protected function reportView(): string
    {
        return 'accounting::receivables.statements';
    }

    protected function printRoute(): string
    {
        return 'receivables-documents.statements';
    }

    protected function reportData(ReceivablesService $receivables): array
    {
        return ['accounts' => $receivables->accounts($this->filters())];
    }
}
