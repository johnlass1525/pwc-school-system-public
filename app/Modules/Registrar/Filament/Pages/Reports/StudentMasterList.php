<?php

namespace App\Modules\Registrar\Filament\Pages\Reports;

use App\Modules\Students\Enums\Sex;
use App\Modules\Students\Enums\StudentStatus;
use App\Modules\Students\Models\Student;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/** Reports > Student Master List: every student with their school record. */
class StudentMasterList extends EnrollmentReport
{
    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Student Master List';

    protected static ?string $title = 'Student master list';

    protected static ?string $slug = 'reports/student-master-list';

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => Student::query()->with(['gradeLevel', 'program']))
            ->defaultSort('last_name')
            ->columns([
                TextColumn::make('student_no')->label('Student ID')->searchable()->sortable(),
                TextColumn::make('lrn')->label('LRN')->placeholder('-')->searchable()->toggleable(),
                TextColumn::make('last_name')->label('Name')->formatStateUsing(fn ($state, Student $record) => $record->full_name)
                    ->searchable(['last_name', 'first_name', 'middle_name'])->sortable(),
                TextColumn::make('sex')->badge()->color('gray'),
                TextColumn::make('birthdate')->date('M j, Y')->toggleable(),
                TextColumn::make('gradeLevel.name')->label('Year level')->placeholder('-'),
                TextColumn::make('program.code')->label('Course / strand')->placeholder('-'),
                TextColumn::make('entry_status')->label('Entry')->badge()->placeholder('-')->toggleable(),
                TextColumn::make('status')->badge(),
                TextColumn::make('address')->placeholder('-')->wrap()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('contact_no')->label('Contact no.')->placeholder('-')->toggleable(),
                TextColumn::make('email')->placeholder('-')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->options(StudentStatus::class),
                SelectFilter::make('sex')->options(Sex::class),
                static::levelFilter(),
                static::programFilter(),
            ]);
    }
}
