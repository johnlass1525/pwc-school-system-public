<?php

namespace App\Modules\Registrar\Filament\Pages\RegistrarReports;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\EnrollmentStatus;
use App\Modules\Registrar\Enums\SubjectRemark;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Registrar\Models\Term;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Registrar > Top Students: students of a department ranked by their unit-weighted average for the semester (College
 * GWA: lowest first; other departments: highest first). Only students with every subject graded and passed (dropped
 * subjects left out) are ranked.
 */
class TopStudents extends RegistrarReport
{
    protected static ?string $title = 'Top Students';

    protected static ?string $slug = 'top-students';

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => Enrollment::query()->with(['student', 'program', 'gradeLevel', 'section'])
                ->where('is_old_record', false)->where('status', '!=', EnrollmentStatus::Withdrawn->value)
                ->whereHas('subjects', fn (Builder $q) => $this->counted($q)->whereNotNull('final_grade'))
                ->whereDoesntHave('subjects', fn (Builder $q) => $this->counted($q)
                    ->where(fn (Builder $q) => $q->whereNull('final_grade')->orWhere('remark', '!=', SubjectRemark::Passed->value)->orWhereNull('remark')))
                ->addSelect(['average' => $this->average(), 'units' => $this->units()]))
            ->modifyQueryUsing(fn (Builder $query) => $query->orderBy('average', $this->usesPoints() ? 'asc' : 'desc'))
            ->heading('Ranked by average')
            ->description('Every subject graded and passed; unit-weighted average of final grades.')
            ->paginated([10, 25, 50, 100])->defaultPaginationPageOption(25)
            ->emptyStateHeading('No ranked students')
            ->columns([
                TextColumn::make('rank')->label('Rank')->rowIndex(),
                TextColumn::make('student.student_no')->label('Student ID'),
                TextColumn::make('student.last_name')->label('Name')->state(fn (Enrollment $record) => $record->student->full_name)
                    ->searchable(['last_name', 'first_name']),
                TextColumn::make('program.code')->label('Course / strand')->placeholder('-'),
                TextColumn::make('gradeLevel.name')->label('Year level'),
                TextColumn::make('section.name')->label('Section')->placeholder('-'),
                TextColumn::make('units')->label('Units')->alignEnd()->numeric(1),
                TextColumn::make('average')->label('Average')->alignEnd()
                    ->formatStateUsing(fn ($state) => number_format((float) $state, 2)),
            ])
            ->filters([
                SelectFilter::make('department')->options(Department::class)->default(Department::College->value)->selectablePlaceholder(false)
                    ->query(fn (Builder $query, array $data) => $query->whereHas('gradeLevel', fn (Builder $l) => $l->where('department', $data['value'] ?? Department::College->value))),
                static::schoolYearFilter('term'),
                static::semesterFilter('term')->default(fn () => Term::current()?->type->value),
                static::programFilter(),
                static::levelFilter(),
            ]);
    }

    private function usesPoints(): bool
    {
        $department = Department::tryFrom((string) ($this->tableFilters['department']['value'] ?? Department::College->value)) ?? Department::College;

        return $department->usesPointScale();
    }

    /** Subjects that count: not dropped or withdrawn. */
    private function counted(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q->whereNull('enrollment_subjects.remark')->orWhereNotIn('enrollment_subjects.remark', array_map(fn (SubjectRemark $r) => $r->value, SubjectRemark::dropped())));
    }

    private function average(): Builder
    {
        return $this->lines()->select(DB::raw('sum(enrollment_subjects.final_grade * subjects.units) / nullif(sum(subjects.units), 0)'));
    }

    private function units(): Builder
    {
        return $this->lines()->select(DB::raw('sum(subjects.units)'));
    }

    private function lines(): Builder
    {
        return $this->counted(EnrollmentSubject::query()->join('subjects', 'subjects.id', '=', 'enrollment_subjects.subject_id')
            ->whereColumn('enrollment_subjects.enrollment_id', 'enrollments.id')->whereNotNull('enrollment_subjects.final_grade'));
    }
}
