<?php

namespace App\Modules\Registrar\Filament\Pages\RegistrarReports;

use App\Modules\Registrar\Enums\EnrollmentStatus;
use App\Modules\Registrar\Enums\SubjectRemark;
use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Registrar\Models\Term;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Registrar > Reports > Promotional Report: each student's subjects of the semester with units, final grade and
 * remark, grouped by student (as submitted to CHED / DepEd after grades are final).
 */
class PromotionalReport extends RegistrarReport
{
    protected static ?string $title = 'Promotional Report';

    protected static ?string $slug = 'registrar-reports/promotional';

    public function table(Table $table): Table
    {
        return $table
            ->query(EnrollmentSubject::query()->with(['subject', 'enrollment.student', 'enrollment.program', 'enrollment.gradeLevel'])
                ->whereHas('enrollment', fn (Builder $q) => $q->where('is_old_record', false)->where('status', '!=', EnrollmentStatus::Withdrawn->value))
                ->where(fn (Builder $q) => $q->whereNull('remark')->orWhereNotIn('remark', array_map(fn (SubjectRemark $r) => $r->value, SubjectRemark::dropped()))))
            ->groups([
                Group::make('enrollment_id')->label('Student')->collapsible()
                    ->getTitleFromRecordUsing(fn (EnrollmentSubject $record) => "{$record->enrollment->student->student_no} - {$record->enrollment->student->full_name}"
                        .' ('.collect([$record->enrollment->program?->code, $record->enrollment->gradeLevel?->name])->filter()->implode(', ').')'),
            ])
            ->defaultGroup('enrollment_id')
            ->heading('Subjects and final grades')
            ->paginated([50, 100, 200])->defaultPaginationPageOption(100)
            ->columns([
                TextColumn::make('subject.code')->label('Subject code'),
                TextColumn::make('subject.name')->label('Descriptive title')->wrap(),
                TextColumn::make('subject.units')->label('Units')->alignEnd(),
                TextColumn::make('final_grade')->label('Final grade')->placeholder('-'),
                TextColumn::make('remark')->badge()->placeholder('No grade'),
            ])
            ->filters([
                static::schoolYearFilter('enrollment.term'),
                static::semesterFilter('enrollment.term')->default(fn () => Term::current()?->type->value),
                static::programFilter('enrollment'),
                static::levelFilter('enrollment'),
                SelectFilter::make('remark')->options(SubjectRemark::class),
            ]);
    }
}
