<?php

namespace App\Modules\Accounting\Filament\Resources\JournalEntries\Pages;

use App\Modules\Accounting\Filament\Resources\JournalEntries\JournalEntryResource;
use Filament\Resources\Pages\ViewRecord;

class ViewJournalEntry extends ViewRecord
{
    protected static string $resource = JournalEntryResource::class;

    protected function getHeaderActions(): array
    {
        return [JournalEntryResource::reverseAction()];
    }
}
