<?php

namespace App\Modules\Accounting\Filament\Resources\JournalEntries\Pages;

use App\Modules\Accounting\Filament\Resources\JournalEntries\JournalEntryResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListJournalEntries extends ListRecords
{
    protected static string $resource = JournalEntryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('print')->label('Print journal')->icon(Heroicon::OutlinedPrinter)->color('gray')
                ->modalHeading('Print the general journal')->modalSubmitActionLabel('Print')
                ->schema([
                    DatePicker::make('from')->label('From')->required()->default(today()->startOfMonth()),
                    DatePicker::make('to')->label('To')->required()->default(today()),
                ])
                // The PDF opens in a new tab; the list stays.
                ->action(fn (array $data) => $this->js('window.open('.json_encode(route('books-documents.journal', ['from' => $data['from'], 'to' => $data['to']])).', "_blank")')),
            CreateAction::make()->label('New journal entry'),
        ];
    }
}
