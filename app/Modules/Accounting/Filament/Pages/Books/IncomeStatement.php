<?php

namespace App\Modules\Accounting\Filament\Pages\Books;

use App\Modules\Accounting\Services\FinancialReportService;
use App\Modules\Registrar\Models\SchoolYear;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/** Accounting > Income Statement: revenues less discounts and scholarships, expenses, and net income for a period. */
class IncomeStatement extends BooksReportPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPresentationChartLine;

    protected static ?int $navigationSort = 50;

    protected static ?string $navigationLabel = 'Income Statement';

    protected static ?string $title = 'Income Statement';

    protected static ?string $slug = 'books/income-statement';

    public function mount(): void
    {
        $year = SchoolYear::current();
        $this->form->fill([
            'from' => $year?->starts_on?->toDateString() ?? today()->startOfYear()->toDateString(),
            'to' => today()->toDateString(),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Grid::make(['default' => 1, 'md' => 4])->schema([DatePicker::make('from')->required()->live(), DatePicker::make('to')->required()->live()]),
        ]);
    }

    protected function printUrl(): ?string
    {
        return route('books-documents.income-statement', array_filter(['from' => $this->data['from'] ?? null, 'to' => $this->data['to'] ?? null]));
    }

    protected function reportView(): string
    {
        return 'accounting::books.income-statement';
    }

    protected function reportData(FinancialReportService $reports): array
    {
        $from = $this->data['from'] ?? today()->startOfYear()->toDateString();
        $to = $this->data['to'] ?? today()->toDateString();

        return ['from' => $from, 'to' => $to, 'income' => $reports->incomeStatement($from, $to)];
    }
}
