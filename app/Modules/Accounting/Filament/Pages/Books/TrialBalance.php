<?php

namespace App\Modules\Accounting\Filament\Pages\Books;

use App\Modules\Accounting\Services\FinancialReportService;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/** Accounting > Trial Balance: every account's debit or credit balance at a date; the two totals must agree. */
class TrialBalance extends BooksReportPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedScale;

    protected static ?int $navigationSort = 40;

    protected static ?string $navigationLabel = 'Trial Balance';

    protected static ?string $title = 'Trial Balance';

    protected static ?string $slug = 'books/trial-balance';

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
        return route('books-documents.trial-balance', ['as_of' => $this->data['as_of'] ?? today()->toDateString()]);
    }

    protected function reportView(): string
    {
        return 'accounting::books.trial-balance';
    }

    protected function reportData(FinancialReportService $reports): array
    {
        $asOf = $this->data['as_of'] ?? today()->toDateString();

        return ['asOf' => $asOf, 'trial' => $reports->trialBalance($asOf)];
    }
}
