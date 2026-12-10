<?php

namespace App\Modules\Registrar\Filament\Pages\RegistrarReports;

use App\Modules\Registrar\Enums\EnrollmentStatus;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\Term;
use App\Modules\Students\Models\Guardian;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Registrar > Reports > Students Info from GSPIS: the student personal information sheet data of the semester's
 * enrolled students (sex, birthdate and place, nationality, address, contact, email, primary guardian and last school).
 */
class StudentsInfo extends RegistrarReport
{
    protected static ?string $title = 'Students Info from GSPIS';

    protected static ?string $slug = 'registrar-reports/students-info';

    public function table(Table $table): Table
    {
        return $table
            ->query(Enrollment::query()->with(['student.guardians', 'program', 'gradeLevel'])
                ->where('is_old_record', false)->where('status', '!=', EnrollmentStatus::Withdrawn->value))
            ->heading('Student personal information')
            ->defaultSort('program_id')
            ->paginated([25, 50, 100])->defaultPaginationPageOption(50)
            ->columns([
                TextColumn::make('student.student_no')->label('Student ID')->searchable(),
                TextColumn::make('student.last_name')->label('Name')->state(fn (Enrollment $record) => $record->student->full_name)
                    ->searchable(['last_name', 'first_name']),
                TextColumn::make('program.code')->label('Course / strand')->placeholder('-')->description(fn (Enrollment $record) => $record->gradeLevel?->name),
                TextColumn::make('student.sex')->label('Sex'),
                TextColumn::make('student.birthdate')->label('Birthdate')->date('M j, Y')->placeholder('-')
                    ->description(fn (Enrollment $record) => $record->student->birthplace),
                TextColumn::make('student.nationality')->label('Nationality')->placeholder('-'),
                TextColumn::make('student.address')->label('Address')->placeholder('-')->wrap(),
                TextColumn::make('student.contact_no')->label('Contact no.')->placeholder('-')->description(fn (Enrollment $record) => $record->student->email),
                TextColumn::make('guardian')->label('Guardian')->placeholder('-')->wrap()
                    ->state(function (Enrollment $record) {
                        /** @var Guardian|null $guardian */
                        $guardian = $record->student->guardians->sortByDesc(fn (Guardian $g) => (bool) $g->pivot->is_primary)->first();

                        return $guardian ? trim("{$guardian->first_name} {$guardian->last_name}".($guardian->contact_no ? " ({$guardian->contact_no})" : '')) : null;
                    }),
                TextColumn::make('student.last_school')->label('Last school')->placeholder('-')->wrap(),
            ])
            ->filters([
                static::schoolYearFilter('term'),
                static::semesterFilter('term')->default(fn () => Term::current()?->type->value),
                static::programFilter(),
                static::levelFilter(),
            ]);
    }
}
