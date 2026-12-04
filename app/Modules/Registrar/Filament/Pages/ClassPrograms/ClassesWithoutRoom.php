<?php

namespace App\Modules\Registrar\Filament\Pages\ClassPrograms;

use App\Modules\Registrar\Filament\Pages\ClassPrograms as NewClassProgram;
use App\Modules\Registrar\Filament\Pages\Reports\EnrollmentReport;
use App\Modules\Registrar\Models\ClassSchedule;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Class Programs > Class Program without Room Assignment: classes of the semester that have no room yet (TBA). */
class ClassesWithoutRoom extends EnrollmentReport
{
    protected static ?string $navigationParentItem = 'Class Programs';

    protected static ?int $navigationSort = 6;

    protected static ?string $navigationLabel = 'Class Program without Room Assignment';

    protected static ?string $title = 'Class program without room assignment';

    protected static ?string $slug = 'class-programs/without-room';

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => ClassSchedule::query()->with(['subject', 'section', 'instructor', 'term'])->whereNull('room_id'))
            ->defaultSort('section_id')
            ->columns([
                TextColumn::make('section.name')->label('Section')->sortable(),
                TextColumn::make('subject.code')->label('Code')->weight('bold')->searchable(),
                TextColumn::make('subject.name')->label('Subject')->searchable()->wrap(),
                TextColumn::make('schedule_text')->label('Schedule'),
                TextColumn::make('instructor.full_name')->label('Instructor')->placeholder('TBA'),
                TextColumn::make('term.name')->label('School year / semester')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                static::schoolYearFilter('term'),
                static::semesterFilter('term'),
                static::levelFilter('section'),
                static::programFilter('section'),
            ])
            ->recordUrl(fn (ClassSchedule $record) => NewClassProgram::getUrl())
            ->emptyStateHeading('Every class has a room')
            ->emptyStateDescription('Rooms are set on New Class Program/Sections (edit the schedule).');
    }
}
