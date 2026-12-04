<?php

namespace App\Modules\Registrar\Filament\Pages\ClassPrograms;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Filament\Pages\Reports\EnrollmentReport;
use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Services\FacultyLoadService;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Class Programs > Subject Offering Per College/Dept: the subjects offered this semester grouped by course (college
 * program / Senior High strand) or, for Pre-Nursery to Grade 10, by department.
 */
class SubjectOfferingPerDepartment extends EnrollmentReport
{
    protected static ?string $navigationParentItem = 'Class Programs';

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'Subject Offering Per College/Dept';

    protected static ?string $title = 'Subject offering per college / department';

    protected static ?string $slug = 'class-programs/per-department';

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => ClassSchedule::query()->with(['subject', 'section.program', 'section.gradeLevel', 'room', 'instructor', 'term']))
            ->defaultGroup(Group::make('section.program_id')->label('Course / department')
                ->getTitleFromRecordUsing(fn (ClassSchedule $record) => $record->section->program
                    ? "{$record->section->program->code} - {$record->section->program->name}"
                    : (string) $record->section->gradeLevel?->department->getLabel()))
            ->defaultSort('subject_id')
            ->columns([
                TextColumn::make('subject.code')->label('Code')->weight('bold')->searchable(),
                TextColumn::make('subject.name')->label('Subject')->searchable()->wrap(),
                TextColumn::make('units')->label('Units')->state(fn (ClassSchedule $record) => number_format(FacultyLoadService::classUnits($record->subject), 1)),
                TextColumn::make('section.name')->label('Section'),
                TextColumn::make('schedule_text')->label('Schedule'),
                TextColumn::make('room.code')->label('Room')->placeholder('TBA'),
                TextColumn::make('instructor.full_name')->label('Instructor')->placeholder('TBA'),
            ])
            ->filters([
                static::schoolYearFilter('term'),
                static::semesterFilter('term'),
                SelectFilter::make('department')->label('Department')
                    ->options(collect(Department::cases())->mapWithKeys(fn (Department $d) => [$d->value => $d->getLabel()])->all())
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null,
                        fn (Builder $q, $department) => $q->whereHas('section.gradeLevel', fn (Builder $l) => $l->where('department', $department)))),
                static::programFilter('section'),
            ]);
    }
}
