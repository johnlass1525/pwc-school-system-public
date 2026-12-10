<?php

namespace App\Modules\Registrar\Filament\Pages\RegistrarReports;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\EnrollmentStatus;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\Term;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Registrar > Reports > Certificate of Enrolment and Billing (CHED): the semester's enrolled College students with
 * their course, year level, units, and the fees billed from their assessment (tuition, other fees, discount, net), as
 * attached to CHED billing (e.g. Tertiary Education Subsidy / free tuition claims).
 */
class ChedEnrolmentBilling extends RegistrarReport
{
    protected static ?string $title = 'Certificate of Enrolment and Billing (CHED)';

    protected static ?string $slug = 'registrar-reports/ched-enrolment-billing';

    public function table(Table $table): Table
    {
        $money = fn (TextColumn $column) => $column->alignEnd()->numeric(2)->placeholder('-');

        return $table
            ->query(Enrollment::query()->with(['student', 'program', 'gradeLevel', 'assessment'])
                ->where('is_old_record', false)->where('status', '!=', EnrollmentStatus::Withdrawn->value)
                ->whereHas('gradeLevel', fn (Builder $q) => $q->where('department', Department::College->value)))
            ->heading('Enrolled College students and fees billed')
            ->defaultSort('program_id')
            ->paginated([25, 50, 100])->defaultPaginationPageOption(50)
            ->columns([
                TextColumn::make('seq')->label('#')->rowIndex(),
                TextColumn::make('student.student_no')->label('Student ID')->searchable(),
                TextColumn::make('student.last_name')->label('Name')->state(fn (Enrollment $record) => $record->student->full_name)
                    ->searchable(['last_name', 'first_name']),
                TextColumn::make('student.sex')->label('Sex'),
                TextColumn::make('program.code')->label('Course')->placeholder('-'),
                TextColumn::make('gradeLevel.name')->label('Year level'),
                TextColumn::make('units')->label('Units')->alignEnd()
                    ->state(fn (Enrollment $record) => number_format((float) ($record->assessment?->tuition_units ?? 0), 1)),
                $money(TextColumn::make('assessment.tuition_total')->label('Tuition')),
                $money(TextColumn::make('other_fees')->label('Other fees')
                    ->state(fn (Enrollment $record) => $record->assessment ? (float) $record->assessment->gross - (float) $record->assessment->tuition_total : null)),
                $money(TextColumn::make('assessment.discount')->label('Discount')),
                $money(TextColumn::make('assessment.net')->label('Total billed')),
            ])
            ->filters([
                static::schoolYearFilter('term'),
                static::semesterFilter('term')->default(fn () => Term::current()?->type->value),
                static::programFilter(),
                static::levelFilter(),
                TernaryFilter::make('assessed')->label('Assessed')
                    ->queries(true: fn (Builder $query) => $query->whereHas('assessment'), false: fn (Builder $query) => $query->whereDoesntHave('assessment')),
            ]);
    }
}
