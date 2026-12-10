<?php

namespace App\Modules\Registrar\Filament\Pages\RegistrarReports;

use App\Modules\Registrar\Enums\EnrollmentStatus;
use App\Modules\Registrar\Enums\SubjectRemark;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\Term;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Registrar > Reports > List of Students Per Grades Status: the semester's students with how many of their subjects
 * are passed, failed, INC, dropped or still without a grade; show only those with failed subjects, INC, missing
 * grades, or all passed.
 */
class StudentsPerGradeStatus extends RegistrarReport
{
    protected static ?string $title = 'List of Students Per Grades Status';

    protected static ?string $slug = 'registrar-reports/students-per-grade-status';

    public function table(Table $table): Table
    {
        $remark = fn (SubjectRemark ...$remarks) => fn (Builder $q) => $q->whereIn('remark', array_map(fn (SubjectRemark $r) => $r->value, $remarks));

        return $table
            ->query(Enrollment::query()->with(['student', 'program', 'gradeLevel', 'section'])
                ->where('is_old_record', false)->where('status', '!=', EnrollmentStatus::Withdrawn->value)
                ->withCount([
                    'subjects as passed_count' => $remark(SubjectRemark::Passed),
                    'subjects as failed_count' => $remark(SubjectRemark::Failed),
                    'subjects as inc_count' => $remark(SubjectRemark::Incomplete),
                    'subjects as dropped_count' => $remark(...SubjectRemark::dropped()),
                    'subjects as ungraded_count' => fn (Builder $q) => $q->whereNull('remark'),
                ]))
            ->heading('Students and the status of their grades')
            ->defaultSort('program_id')
            ->paginated([25, 50, 100])->defaultPaginationPageOption(50)
            ->columns([
                TextColumn::make('student.student_no')->label('Student ID')->searchable(),
                TextColumn::make('student.last_name')->label('Name')->state(fn (Enrollment $record) => $record->student->full_name)
                    ->searchable(['last_name', 'first_name']),
                TextColumn::make('program.code')->label('Course / strand')->placeholder('-'),
                TextColumn::make('gradeLevel.name')->label('Year level'),
                TextColumn::make('section.name')->label('Section')->placeholder('-'),
                TextColumn::make('passed_count')->label('Passed')->alignEnd(),
                TextColumn::make('failed_count')->label('Failed')->alignEnd()->color(fn ($state) => $state > 0 ? 'danger' : null),
                TextColumn::make('inc_count')->label('INC')->alignEnd()->color(fn ($state) => $state > 0 ? 'warning' : null),
                TextColumn::make('dropped_count')->label('Dropped')->alignEnd(),
                TextColumn::make('ungraded_count')->label('No grade yet')->alignEnd(),
            ])
            ->filters([
                static::schoolYearFilter('term'),
                static::semesterFilter('term')->default(fn () => Term::current()?->type->value),
                static::programFilter(),
                static::levelFilter(),
                SelectFilter::make('grade_status')->label('Show')
                    ->options(['failed' => 'With failed subjects', 'inc' => 'With INC', 'ungraded' => 'With subjects not graded yet', 'all_passed' => 'All subjects passed'])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        'failed' => $query->whereHas('subjects', $remark(SubjectRemark::Failed)),
                        'inc' => $query->whereHas('subjects', $remark(SubjectRemark::Incomplete)),
                        'ungraded' => $query->whereHas('subjects', fn (Builder $q) => $q->whereNull('remark')),
                        'all_passed' => $query->whereHas('subjects', $remark(SubjectRemark::Passed))
                            ->whereDoesntHave('subjects', fn (Builder $q) => $q->whereNull('remark')->orWhereIn('remark', [SubjectRemark::Failed->value, SubjectRemark::Incomplete->value])),
                        default => $query,
                    }),
            ]);
    }
}
