<?php

namespace App\Modules\Registrar\Filament\Pages\RegistrarReports;

use App\Modules\Registrar\Filament\Pages\Graduates\CandidatesForGraduation;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Registrar > Reports > Records of Candidate for Graduation: the printable list of the semester's candidates for
 * graduation (last year level of their curriculum) with units required, earned and being taken, and their standing.
 * Recording graduates is done on Graduates > Candidates for Graduation.
 */
class CandidatesRecords extends CandidatesForGraduation
{
    protected static string|UnitEnum|null $navigationGroup = 'Registrar';

    protected static ?string $title = 'Records of Candidate for Graduation';

    protected static ?string $slug = 'registrar-reports/candidates-records';

    public function table(Table $table): Table
    {
        return parent::table($table)
            ->heading('Candidates for graduation')
            ->recordActions([
                Action::make('checklist')->label('Checklist')->icon(Heroicon::OutlinedClipboardDocumentList)->color('gray')
                    ->url(fn ($record) => route('documents.checklist', $record->student_id), shouldOpenInNewTab: true),
            ])
            ->toolbarActions([]);
    }
}
