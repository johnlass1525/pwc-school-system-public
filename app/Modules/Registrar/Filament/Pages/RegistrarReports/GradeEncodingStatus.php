<?php

namespace App\Modules\Registrar\Filament\Pages\RegistrarReports;

use App\Modules\HR\Models\Employee;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Models\GradeSheet;
use App\Modules\Registrar\Models\Term;
use App\Modules\Registrar\Services\GradingService;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Registrar > Reports > Grade Encoding Status: each class of the semester (subject and section, one row even with
 * separate lecture and laboratory schedules) with its instructor and the status of its grade sheet per grading period
 * (not started, encoded, submitted, returned, verified).
 */
class GradeEncodingStatus extends RegistrarReport
{
    protected static ?string $title = 'Grade Encoding Status';

    protected static ?string $slug = 'registrar-reports/grade-encoding-status';

    public function table(Table $table): Table
    {
        return $table
            ->query(ClassSchedule::query()->with(['subject', 'section.gradeLevel', 'instructor', 'term'])
                ->whereIn('id', ClassSchedule::query()->selectRaw('min(id)')->groupBy('term_id', 'section_id', 'subject_id')))
            ->heading('Grade sheets per class')
            ->defaultSort('section_id')
            ->paginated([25, 50, 100])->defaultPaginationPageOption(50)
            ->columns([
                TextColumn::make('subject.code')->label('Subject')->searchable()->description(fn (ClassSchedule $record) => $record->subject->name),
                TextColumn::make('section.name')->label('Section')->description(fn (ClassSchedule $record) => $record->section?->gradeLevel?->name),
                TextColumn::make('instructor.full_name')->label('Instructor')->placeholder('Not assigned'),
                TextColumn::make('periods')->label('Grade sheets')->listWithLineBreaks()
                    ->state(fn (ClassSchedule $record) => $this->periodStatuses($record)),
            ])
            ->filters([
                static::schoolYearFilter('term'),
                static::semesterFilter('term')->default(fn () => Term::current()?->type->value),
                SelectFilter::make('instructor_id')->label('Instructor')->searchable()
                    ->options(fn () => Employee::query()->whereIn('id', ClassSchedule::query()->whereNotNull('instructor_id')->select('instructor_id'))
                        ->get()->sortBy('full_name')->pluck('full_name', 'id')->all()),
                SelectFilter::make('department')->options(Department::class)
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null,
                        fn (Builder $q, $value) => $q->whereHas('section.gradeLevel', fn (Builder $l) => $l->where('department', $value)))),
            ]);
    }

    /** @return list<string> "Prelim: Verified", "Midterm: Not started", ... */
    private function periodStatuses(ClassSchedule $schedule): array
    {
        $section = $schedule->section;
        if (! $section?->gradeLevel) {
            return [];
        }
        $sheets = GradeSheet::query()->where('term_id', $schedule->term_id)->where('section_id', $schedule->section_id)
            ->where('subject_id', $schedule->subject_id)->get()->keyBy('period');

        return collect(app(GradingService::class)->periods($section->gradeLevel->department, $section->school_year_id))
            ->map(fn (string $label, string $period) => "{$label}: ".($sheets->get($period)?->status?->getLabel() ?? 'Not started'))
            ->values()->all();
    }
}
