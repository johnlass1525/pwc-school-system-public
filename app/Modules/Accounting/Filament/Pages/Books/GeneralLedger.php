<?php

namespace App\Modules\Accounting\Filament\Pages\Books;

use App\Modules\Accounting\Filament\Resources\JournalEntries\JournalEntryResource;
use App\Modules\Accounting\Models\ChartAccount;
use App\Modules\Accounting\Services\FinancialReportService;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Url;

/** Accounting > General Ledger: one account's entries for a period, opening balance, running balance, closing balance. */
class GeneralLedger extends BooksReportPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static ?int $navigationSort = 30;

    protected static ?string $navigationLabel = 'General Ledger';

    protected static ?string $title = 'General Ledger';

    protected static ?string $slug = 'books/general-ledger';

    #[Url]
    public ?int $account = null;

    public function mount(): void
    {
        $this->form->fill([
            'chart_account_id' => $this->account ?? ChartAccount::query()->where('system_key', 'cash_on_hand')->value('id'),
            'from' => today()->startOfMonth()->toDateString(),
            'to' => today()->toDateString(),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Grid::make(['default' => 1, 'md' => 4])->schema([
                Select::make('chart_account_id')->label('Account')->required()->searchable()->live()->columnSpan(['md' => 2])
                    ->options(fn () => ChartAccount::query()->orderBy('code')->get()->mapWithKeys(fn (ChartAccount $a) => [$a->id => $a->label()])->all())
                    ->afterStateUpdated(fn ($state) => $this->account = $state ? (int) $state : null),
                DatePicker::make('from')->required()->live(),
                DatePicker::make('to')->required()->live(),
            ]),
        ]);
    }

    protected function printUrl(): ?string
    {
        $account = $this->data['chart_account_id'] ?? null;

        return $account && ($this->data['from'] ?? null) && ($this->data['to'] ?? null)
            ? route('books-documents.ledger', ['account' => $account, 'from' => $this->data['from'], 'to' => $this->data['to']])
            : null;
    }

    protected function reportView(): string
    {
        return 'accounting::books.general-ledger';
    }

    protected function reportData(FinancialReportService $reports): array
    {
        $account = ChartAccount::query()->find($this->data['chart_account_id'] ?? null);
        $from = $this->data['from'] ?? null;
        $to = $this->data['to'] ?? null;

        return [
            'ledger' => $account && $from && $to ? $reports->generalLedger($account, $from, $to) : null,
            'from' => $from, 'to' => $to,
            'entryUrl' => fn (int $id) => JournalEntryResource::getUrl('view', ['record' => $id]),
        ];
    }
}
