<?php

namespace App\Modules\Registrar\Filament\Pages\Admission;

use App\Modules\Registrar\Filament\Pages\RegistrarReports\RegistrarReport;
use App\Modules\Registrar\Models\SchoolYear;
use App\Modules\Registrar\Services\EntranceDataService;
use App\Modules\Students\Enums\EntryStatus;
use App\Modules\Students\Models\Student;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Registrar > Admission Requirements > Admission Requirements Report: the students admitted in a school year with the
 * admission requirements of their department, course and school year of entry, the documents they presented (Entrance
 * Data) and those still lacking.
 */
class AdmissionRequirementsReport extends RegistrarReport
{
    protected static ?string $title = 'Admission Requirements Report';

    protected static ?string $slug = 'admission/requirements-report';

    /** @var array<int, array{required: list<string>, submitted: list<string>, lacking: list<string>}> */
    private array $status = [];

    public function table(Table $table): Table
    {
        return $table
            ->query(Student::query()->with(['program', 'gradeLevel', 'entranceData', 'entryTerm.schoolYear']))
            ->heading('Admitted students and their documents')
            ->defaultSort('last_name')
            ->paginated([25, 50, 100])->defaultPaginationPageOption(50)
            ->columns([
                TextColumn::make('student_no')->label('Student ID')->searchable(),
                TextColumn::make('full_name')->label('Name')->searchable(['last_name', 'first_name']),
                TextColumn::make('program.code')->label('Course / strand')->placeholder('-')->description(fn (Student $record) => $record->gradeLevel?->name),
                TextColumn::make('entry_status')->label('Entry status')->badge(),
                TextColumn::make('admitted')->label('Admitted')->placeholder('-')
                    ->state(fn (Student $record) => ($record->entranceData?->admission_date ?? $record->admitted_on)?->format('M j, Y')),
                TextColumn::make('submitted')->label('Presented')->alignEnd()
                    ->state(fn (Student $record) => count(array_intersect($this->status($record)['submitted'], $this->status($record)['required'])).' of '.count($this->status($record)['required'])),
                TextColumn::make('lacking')->label('Lacking')->listWithLineBreaks()->placeholder('None')
                    ->state(fn (Student $record) => $this->status($record)['lacking'])
                    ->color('danger'),
            ])
            ->filters([
                SelectFilter::make('entry_year')->label('School year admitted')
                    ->options(fn () => SchoolYear::query()->orderByDesc('starts_on')->pluck('name', 'id')->all())
                    ->default(fn () => SchoolYear::current()?->id)
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null,
                        fn (Builder $q, $value) => $q->whereHas('entryTerm', fn (Builder $t) => $t->where('school_year_id', $value)))),
                SelectFilter::make('entry_status')->label('Entry status')->options(EntryStatus::class),
                static::programFilter(),
            ]);
    }

    /** @return array{required: list<string>, submitted: list<string>, lacking: list<string>} */
    protected function status(Student $student): array
    {
        return $this->status[$student->id] ??= app(EntranceDataService::class)->documentStatus($student);
    }

    protected function forgetStatus(Student $student): void
    {
        unset($this->status[$student->id]);
    }
}
