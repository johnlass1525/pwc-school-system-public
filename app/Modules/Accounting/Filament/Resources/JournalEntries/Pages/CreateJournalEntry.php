<?php

namespace App\Modules\Accounting\Filament\Resources\JournalEntries\Pages;

use App\Modules\Accounting\Filament\Resources\JournalEntries\JournalEntryResource;
use App\Modules\Accounting\Services\JournalService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/** A manual journal entry, posted through JournalService (balanced, numbered, audited). */
class CreateJournalEntry extends CreateRecord
{
    protected static string $resource = JournalEntryResource::class;

    protected static bool $canCreateAnother = false;

    /** @param  array<string, mixed>  $data */
    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(JournalService::class)->post([
                'entry_date' => $data['entry_date'], 'description' => $data['description'], 'reference' => $data['reference'] ?? null, 'kind' => 'manual',
            ], array_values($data['lines'] ?? []));
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(collect($e->errors())->mapWithKeys(fn ($messages, $key) => ["data.{$key}" => $messages])->all());
        }
    }

    protected function getRedirectUrl(): string
    {
        return JournalEntryResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
