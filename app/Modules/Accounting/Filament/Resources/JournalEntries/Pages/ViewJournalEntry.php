<?php

namespace App\Modules\Accounting\Filament\Resources\JournalEntries\Pages;

use App\Modules\Accounting\Filament\Resources\JournalEntries\JournalEntryResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

class ViewJournalEntry extends ViewRecord
{
    protected static string $resource = JournalEntryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('print')->label('Print voucher')->icon(Heroicon::OutlinedPrinter)->color('gray')
                ->url(fn () => route('books-documents.voucher', $this->getRecord()), shouldOpenInNewTab: true),
            JournalEntryResource::reverseAction(),
        ];
    }
}
