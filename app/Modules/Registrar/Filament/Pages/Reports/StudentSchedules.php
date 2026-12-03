<?php

namespace App\Modules\Registrar\Filament\Pages\Reports;

use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Models\EnrollmentSubject;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;

/** Reports > Students' Schedules: each enrolled student's subjects with days, time, room and instructor. */
class StudentSchedules extends EnrollmentReport
{
    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = "Students' Schedules";

    protected static ?string $title = "Students' schedules";

    protected static ?string $slug = 'reports/student-schedules';

    /** @return \Illuminate\Support\Collection<int, ClassSchedule> the meetings of the subject in the section it is taken in */
    private function meetings(EnrollmentSubject $line): \Illuminate\Support\Collection
    {
        $sectionId = $line->effectiveSectionId();

        return $sectionId ? ClassSchedule::query()->with(['room', 'instructor'])
            ->where('term_id', $line->enrollment->term_id)->where('section_id', $sectionId)->where('subject_id', $line->subject_id)
            ->orderBy('time_from')->get() : collect();
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => ClassLists::carried())
            ->defaultGroup(Group::make('enrollment_id')->label('Student')
                ->getTitleFromRecordUsing(fn (EnrollmentSubject $record) => "{$record->enrollment->student->student_no} - {$record->enrollment->student->full_name}"
                    ." · {$record->enrollment->gradeLevel?->name}".($record->enrollment->program ? " {$record->enrollment->program->code}" : '')
                    ." · {$record->enrollment->term->name}"))
            ->columns([
                TextColumn::make('enrollment.student.student_no')->label('Student ID')->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('enrollment.student.last_name')->label('Last name')->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('subject.code')->label('Code')->weight('bold'),
                TextColumn::make('subject.name')->label('Subject')->wrap(),
                TextColumn::make('subject.units')->label('Units')->numeric(1),
                TextColumn::make('section_name')->label('Section')->state(fn (EnrollmentSubject $record) => ClassLists::sectionName($record))->placeholder('-'),
                TextColumn::make('schedule')->label('Schedule')
                    ->state(fn (EnrollmentSubject $record) => $this->meetings($record)->map(fn (ClassSchedule $s) => $s->schedule_text)->all())
                    ->listWithLineBreaks()->placeholder('Not scheduled'),
                TextColumn::make('room')->label('Room')
                    ->state(fn (EnrollmentSubject $record) => $this->meetings($record)->map(fn (ClassSchedule $s) => $s->room?->code ?? 'TBA')->unique()->implode(', '))
                    ->placeholder('-'),
                TextColumn::make('instructor')->label('Instructor')
                    ->state(fn (EnrollmentSubject $record) => $this->meetings($record)->map(fn (ClassSchedule $s) => $s->instructor?->full_name)->filter()->unique()->implode(', '))
                    ->placeholder('TBA'),
            ])
            ->filters([
                static::schoolYearFilter('enrollment.term'),
                static::semesterFilter('enrollment.term'),
                static::levelFilter('enrollment'),
                static::programFilter('enrollment'),
            ]);
    }
}
