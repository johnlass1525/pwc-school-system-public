<?php

namespace App\Modules\Registrar\Filament\Pages\RegistrarReports;

use App\Modules\Registrar\Filament\Pages\Graduates\CandidatesForGraduation;
use App\Modules\Registrar\Models\Enrollment;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Registrar > Reports > Official Transcript of Records of Candidate for Graduation: the semester's candidates for
 * graduation, each with Issue TOR (numbered, listed under Issued documents).
 */
class CandidatesTranscripts extends CandidatesForGraduation
{
    use IssuesTranscripts;

    protected static string|UnitEnum|null $navigationGroup = 'Registrar';

    protected static ?string $title = 'Official Transcript of Records of Candidate for Graduation';

    protected static ?string $slug = 'registrar-reports/candidates-tor';

    public function table(Table $table): Table
    {
        return parent::table($table)
            ->heading('Candidates for graduation')
            ->recordActions([$this->issueTorAction(fn (Enrollment $record) => $record->student)])
            ->toolbarActions([]);
    }
}
