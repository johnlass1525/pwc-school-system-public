<?php

namespace App\Modules\Registrar\Filament\Pages\RegistrarReports;

use App\Modules\Registrar\Enums\DocumentType;
use App\Modules\Students\Enums\StudentStatus;
use App\Modules\Students\Models\Student;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Registrar > Reports > Official Transcript of Records: search any student with academic records and issue their
 * official transcript (numbered, listed under Issued documents); shows how many were issued before and the latest.
 */
class OfficialTranscripts extends RegistrarReport
{
    use IssuesTranscripts;

    protected static ?string $title = 'Official Transcript of Records';

    protected static ?string $slug = 'registrar-reports/official-tor';

    public function table(Table $table): Table
    {
        $transcripts = fn (Builder $q) => $q->where('type', DocumentType::Transcript->value);

        return $table
            ->query(Student::query()->with(['program', 'gradeLevel'])->whereHas('enrollments')
                ->withCount(['documentIssuances as tors_issued' => $transcripts])
                ->withMax(['documentIssuances as last_tor_on' => $transcripts], 'issued_at'))
            ->heading('Students with academic records')
            ->defaultSort('last_name')
            ->paginated([15, 30, 50, 100])->defaultPaginationPageOption(30)
            ->columns([
                TextColumn::make('student_no')->label('Student ID')->searchable(),
                TextColumn::make('full_name')->label('Name')->searchable(['last_name', 'first_name']),
                TextColumn::make('program.code')->label('Course / strand')->placeholder('-'),
                TextColumn::make('status')->badge(),
                TextColumn::make('tors_issued')->label('TORs issued')->alignEnd(),
                TextColumn::make('last_tor_on')->label('Last issued')->date('M j, Y')->placeholder('-'),
            ])
            ->filters([
                static::programFilter(),
                SelectFilter::make('status')->options(StudentStatus::class),
            ])
            ->recordActions([$this->issueTorAction(fn (Student $record) => $record)]);
    }
}
