<?php

namespace App\Modules\Registrar\Filament\Pages\RegistrarReports;

use App\Modules\Registrar\Enums\EnrollmentStatus;
use App\Modules\Registrar\Filament\Pages\StudentCourseEvaluation;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Services\ChecklistService;
use App\Modules\Students\Enums\StudentStatus;
use App\Modules\Students\Models\Student;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Registrar > Residency Status: how long each student with a curriculum has been in residence (school years and
 * semesters enrolled here, old records left out), the first and latest school year, and units earned against the
 * curriculum, so students past the normal length of their course stand out.
 */
class ResidencyStatus extends RegistrarReport
{
    protected static ?string $title = 'Residency Status';

    protected static ?string $slug = 'residency-status';

    /** @var array<int, array<string, mixed>> student id => checklist totals, this request */
    private array $totals = [];

    public function table(Table $table): Table
    {
        $regular = fn (Builder $q) => $q->where('is_old_record', false)->where('status', '!=', EnrollmentStatus::Withdrawn->value);

        return $table
            ->query(Student::query()->with(['program', 'gradeLevel', 'curriculum'])->whereNotNull('curriculum_id')
                ->whereHas('enrollments', $regular)
                ->withCount(['enrollments as terms_enrolled' => $regular])
                ->addSelect(['school_years' => self::schoolYearsQuery()]))
            ->heading('Residency of students')
            ->defaultSort('school_years', 'desc')
            ->paginated([15, 30, 50, 100])->defaultPaginationPageOption(30)
            ->columns([
                TextColumn::make('student_no')->label('Student ID')->searchable(),
                TextColumn::make('full_name')->label('Name')->searchable(['last_name', 'first_name']),
                TextColumn::make('program.code')->label('Course / strand')->placeholder('-'),
                TextColumn::make('gradeLevel.name')->label('Year level')->placeholder('-'),
                TextColumn::make('status')->badge(),
                TextColumn::make('school_years')->label('School years in residence')->alignEnd()->sortable(),
                TextColumn::make('terms_enrolled')->label('Terms enrolled')->alignEnd()->sortable(),
                TextColumn::make('units')->label('Units earned / required')->alignEnd()
                    ->state(fn (Student $record) => number_format($this->totals($record)['units_earned'], 1).' / '.number_format($this->totals($record)['units_required'], 1)),
                TextColumn::make('remaining')->label('Subjects left')->alignEnd()
                    ->state(fn (Student $record) => $this->totals($record)['remaining']),
            ])
            ->filters([
                static::programFilter(),
                static::levelFilter(),
                SelectFilter::make('status')->options(StudentStatus::class)->default(StudentStatus::Active->value),
                SelectFilter::make('years')->label('In residence')
                    ->options(['4' => '4 school years or more', '5' => '5 school years or more', '6' => '6 school years or more'])
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn (Builder $q, $years) => $q->where(self::schoolYearsQuery(), '>=', (int) $years))),
            ])
            ->recordActions([
                Action::make('evaluate')->label('Evaluation')->icon(Heroicon::OutlinedClipboardDocumentCheck)->color('gray')
                    ->visible(fn () => StudentCourseEvaluation::canAccess())
                    ->url(fn (Student $record) => StudentCourseEvaluation::getUrl(['student' => $record->id])),
            ]);
    }

    /** Number of school years the student was enrolled here (old records left out). */
    private static function schoolYearsQuery(): Builder
    {
        return Enrollment::query()->join('terms', 'terms.id', '=', 'enrollments.term_id')
            ->whereColumn('enrollments.student_id', 'students.id')->where('enrollments.is_old_record', false)
            ->where('enrollments.status', '!=', EnrollmentStatus::Withdrawn->value)
            ->selectRaw('count(distinct terms.school_year_id)');
    }

    /** @return array<string, mixed> */
    private function totals(Student $student): array
    {
        return $this->totals[$student->id] ??= app(ChecklistService::class)->build($student)['totals'];
    }
}
