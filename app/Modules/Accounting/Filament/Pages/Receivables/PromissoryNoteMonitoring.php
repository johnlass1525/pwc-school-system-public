<?php

namespace App\Modules\Accounting\Filament\Pages\Receivables;

use App\Modules\Accounting\Services\ReceivablesService;
use App\Support\Forms\YearSemesterPicker;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Support\Icons\Heroicon;

/**
 * Receivables > Promissory Note Monitoring: active promissory notes by pay-by date, what the student has paid on
 * that semester since the note and the semester balance: overdue, due this week, not yet due, or kept (settle it).
 */
class PromissoryNoteMonitoring extends ReceivablesPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static ?int $navigationSort = 40;

    protected static ?string $navigationLabel = 'Promissory Note Monitoring';

    protected static ?string $title = 'Promissory Note Monitoring';

    protected static ?string $slug = 'receivables/promissory-notes';

    protected function defaults(): array
    {
        return ['note_status' => null];
    }

    protected function filterFields(): array
    {
        [$year, $semester] = YearSemesterPicker::make('term_id', YearSemesterPicker::terms());

        return [$year, $semester->live()];
    }

    protected function extraFields(): array
    {
        return [
            Select::make('note_status')->label('Show')->placeholder('All active notes')->live()
                ->options(array_combine(ReceivablesService::NOTE_STATUSES, ReceivablesService::NOTE_STATUSES)),
        ];
    }

    protected function reportView(): string
    {
        return 'accounting::receivables.promissory-notes';
    }

    protected function printRoute(): string
    {
        return 'receivables-documents.promissory-notes';
    }

    protected function reportData(ReceivablesService $receivables): array
    {
        return ReceivablesService::promissoryReport($this->filters());
    }
}
