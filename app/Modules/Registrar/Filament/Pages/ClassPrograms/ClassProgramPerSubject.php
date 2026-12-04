<?php

namespace App\Modules\Registrar\Filament\Pages\ClassPrograms;

use App\Modules\Registrar\Filament\Pages\Advising\SearchSubject;
use App\Modules\Registrar\Filament\Pages\Reports\EnrollmentReport;
use App\Modules\Registrar\Models\ClassSchedule;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;

/** Class Programs > Class Program Per Subject: each subject with the sections offering it, schedules, rooms, instructors and seats. */
class ClassProgramPerSubject extends EnrollmentReport
{
    protected static ?string $navigationParentItem = 'Class Programs';

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Class Program Per Subject';

    protected static ?string $title = 'Class program per subject';

    protected static ?string $slug = 'class-programs/per-subject';

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => ClassSchedule::query()->with(['subject', 'section', 'room', 'instructor', 'term']))
            ->defaultGroup(Group::make('subject_id')->label('Subject')
                ->getTitleFromRecordUsing(fn (ClassSchedule $record) => "{$record->subject->code} - {$record->subject->name}"))
            ->defaultSort('time_from')
            ->columns([
                TextColumn::make('subject.code')->label('Code')->searchable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('subject.name')->label('Title')->searchable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('section.name')->label('Section')->description(fn (ClassSchedule $record) => $record->section->typeLabel()),
                TextColumn::make('schedule_text')->label('Schedule'),
                TextColumn::make('room.code')->label('Room')->placeholder('TBA'),
                TextColumn::make('instructor.full_name')->label('Instructor')->placeholder('TBA'),
                TextColumn::make('seats')->label('Students / capacity')
                    ->state(fn (ClassSchedule $record) => SearchSubject::taking($record).' / '.$record->section->capacity),
            ])
            ->filters([
                static::schoolYearFilter('term'),
                static::semesterFilter('term'),
                static::levelFilter('section'),
                static::programFilter('section'),
            ]);
    }
}
