<?php

namespace App\Modules\Registrar\Filament\Pages\RegistrarReports;

use App\Modules\Registrar\Enums\EnrollmentStatus;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\Term;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Registrar > Reports > TESDA Reports: the semester's enrollees of technical-vocational programs (classification TVET
 * or Vocational) with the learner profile TESDA asks for: sex, birthdate, age, address, contact and last school.
 */
class TesdaReports extends RegistrarReport
{
    /** @var list<string> program classifications reported to TESDA */
    public const CLASSIFICATIONS = ['TVET', 'Vocational'];

    protected static ?string $title = 'TESDA Reports';

    protected static ?string $slug = 'registrar-reports/tesda';

    public function table(Table $table): Table
    {
        return $table
            ->query(Enrollment::query()->with(['student', 'program', 'gradeLevel'])
                ->where('is_old_record', false)->where('status', '!=', EnrollmentStatus::Withdrawn->value)
                ->whereHas('program', fn (Builder $q) => $q->whereIn('classification', self::CLASSIFICATIONS)))
            ->heading('Technical-vocational enrollees')
            ->description('Programs whose classification is TVET or Vocational (set on Courses & Strands).')
            ->defaultSort('program_id')
            ->paginated([25, 50, 100])->defaultPaginationPageOption(50)
            ->emptyStateHeading('No TVET enrollees')
            ->columns([
                TextColumn::make('seq')->label('#')->rowIndex(),
                TextColumn::make('program.name')->label('Qualification / program')->wrap(),
                TextColumn::make('student.student_no')->label('Student ID')->searchable(),
                TextColumn::make('student.last_name')->label('Last name')->searchable(),
                TextColumn::make('student.first_name')->label('First name')->searchable(),
                TextColumn::make('student.middle_name')->label('Middle name')->placeholder('-'),
                TextColumn::make('student.sex')->label('Sex'),
                TextColumn::make('student.birthdate')->label('Birthdate')->date('M j, Y')->placeholder('-'),
                TextColumn::make('age')->label('Age')->state(fn (Enrollment $record) => $record->student->birthdate?->age),
                TextColumn::make('student.address')->label('Address')->placeholder('-')->wrap(),
                TextColumn::make('student.contact_no')->label('Contact no.')->placeholder('-'),
                TextColumn::make('student.last_school')->label('Last school')->placeholder('-')->wrap(),
            ])
            ->filters([
                static::schoolYearFilter('term'),
                static::semesterFilter('term')->default(fn () => Term::current()?->type->value),
                SelectFilter::make('program_id')->label('Program')
                    ->options(fn () => Program::query()->whereIn('classification', self::CLASSIFICATIONS)->orderBy('code')->pluck('code', 'id')->all()),
            ]);
    }
}
