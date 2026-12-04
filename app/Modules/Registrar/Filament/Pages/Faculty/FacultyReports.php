<?php

namespace App\Modules\Registrar\Filament\Pages\Faculty;

use App\Modules\Registrar\Filament\Pages\Reports\EnrollmentReport;
use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Services\FacultyLoadService;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Faculty > Reports: the semester's classes grouped by instructor (classes without one under "TBA"), with units,
 * schedule, room and section; filters for classes without an instructor and the section's year level. Printable.
 */
class FacultyReports extends EnrollmentReport
{
    protected static ?string $navigationParentItem = 'Faculty';

    protected static ?int $navigationSort = 7;

    protected static ?string $navigationLabel = 'Reports';

    protected static ?string $title = 'Faculty classes report';

    protected static ?string $slug = 'faculty/reports';

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => ClassSchedule::query()->with(['subject', 'section', 'room', 'instructor', 'term']))
            ->defaultGroup(Group::make('instructor_id')->label('Instructor')
                ->getTitleFromRecordUsing(fn (ClassSchedule $record) => $record->instructor?->full_name ?? 'TBA (no instructor yet)'))
            ->defaultSort('time_from')
            ->columns([
                TextColumn::make('subject.code')->label('Code')->weight('bold')->searchable(),
                TextColumn::make('subject.name')->label('Subject')->wrap(),
                TextColumn::make('section.name')->label('Section'),
                TextColumn::make('units')->label('Units')->state(fn (ClassSchedule $record) => number_format(FacultyLoadService::classUnits($record->subject), 1)),
                TextColumn::make('schedule_text')->label('Schedule'),
                TextColumn::make('room.code')->label('Room')->placeholder('TBA'),
                TextColumn::make('term.name')->label('School year / semester')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                static::schoolYearFilter('term'),
                static::semesterFilter('term'),
                SelectFilter::make('assigned')->label('Instructor')
                    ->options(['tba' => 'No instructor yet (TBA)', 'assigned' => 'With an instructor'])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        'tba' => $query->whereNull('instructor_id'),
                        'assigned' => $query->whereNotNull('instructor_id'),
                        default => $query,
                    }),
                static::levelFilter('section'),
            ]);
    }
}
