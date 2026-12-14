<?php

namespace App\Modules\Accounting\Filament\Pages\Books;

use App\Modules\Accounting\Services\FinancialReportService;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/** Accounting > Balance Sheet: assets, liabilities and equity (with net income to date) at a date. */
class BalanceSheet extends BooksReportPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingLibrary;

    protected static ?int $navigationSort = 60;

    protected static ?string $navigationLabel = 'Balance Sheet';

    protected static ?string $title = 'Balance Sheet';

    protected static ?string $slug = 'books/balance-sheet';

    public function mount(): void
    {
        $this->form->fill(['as_of' => today()->toDateString()]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Grid::make(['default' => 1, 'md' => 4])->schema([DatePicker::make('as_of')->label('As of')->required()->live()]),
        ]);
    }

    protected function printUrl(): ?string
    {
        return route('books-documents.balance-sheet', ['as_of' => $this->data['as_of'] ?? today()->toDateString()]);
    }

    protected function reportView(): string
    {
        return 'accounting::books.balance-sheet';
    }

    protected function reportData(FinancialReportService $reports): array
    {
        $asOf = $this->data['as_of'] ?? today()->toDateString();

        return ['asOf' => $asOf, 'sheet' => $reports->balanceSheet($asOf)];
    }
}
