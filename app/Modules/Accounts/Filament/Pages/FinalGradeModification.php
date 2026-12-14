<?php

namespace App\Modules\Accounts\Filament\Pages;

use App\Modules\Accounts\Filament\Pages\Concerns\SystemTrackingPage;
use App\Modules\Registrar\Enums\SubjectRemark;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Registrar\Models\SchoolYear;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Models\Audit;

class FinalGradeModification extends SystemTrackingPage
{
    protected static ?string $title = 'Final Grade Modification';

    public function getSubheading(): string
    {
        return 'Changes to final subject grades, including grades cleared or completed from INC.';
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(Audit::query()->where('auditable_type', (new EnrollmentSubject)->getMorphClass())
                ->where('event', 'updated')->whereJsonContainsKey('new_values->final_grade')
                ->where(fn (Builder $logs): Builder => $logs->whereNotNull('old_values->final_grade')
                    ->orWhere('old_values->remark', SubjectRemark::Incomplete->value))
                ->with([
                    'user',
                    'auditable.subject',
                    'auditable.enrollment' => fn (BelongsTo $enrollment) => $enrollment->withTrashed()->with(['student', 'term']),
                ]))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Date and time')->dateTime('M j, Y g:i:s A')->sortable(),
                TextColumn::make('student_name')->label('Student')
                    ->state(fn (Audit $record): ?string => $record->auditable?->enrollment?->student?->full_name)
                    ->description(fn (Audit $record): ?string => $record->auditable?->enrollment?->student?->student_no)->placeholder('—')
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereHasMorph('auditable', EnrollmentSubject::class,
                        fn (Builder $subjects): Builder => $subjects->whereHas('enrollment', fn (Builder $enrollments): Builder => $enrollments
                            ->withTrashed()->whereHas('student', fn (Builder $students): Builder => $students
                            ->where(fn (Builder $names): Builder => $names->whereLike('student_no', "%{$search}%")
                                ->orWhereLike('last_name', "%{$search}%")->orWhereLike('first_name', "%{$search}%")))))),
                TextColumn::make('subject_code')->label('Subject')
                    ->state(fn (Audit $record): ?string => $record->auditable?->subject?->code)
                    ->description(fn (Audit $record): ?string => $record->auditable?->subject?->name)->placeholder('—')
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereHasMorph('auditable', EnrollmentSubject::class,
                        fn (Builder $subjects): Builder => $subjects->whereHas('subject', fn (Builder $subject): Builder => $subject
                            ->where(fn (Builder $titles): Builder => $titles->whereLike('code', "%{$search}%")->orWhereLike('name', "%{$search}%"))))),
                TextColumn::make('academic_term')->label('School year / semester')
                    ->state(fn (Audit $record): ?string => $record->auditable?->enrollment?->term?->name)->placeholder('—'),
                TextColumn::make('previous_final')->label('Previous final')
                    ->state(fn (Audit $record): ?string => self::gradeLabel($record->old_values ?? []))->placeholder('—'),
                TextColumn::make('updated_final')->label('Updated final')
                    ->state(fn (Audit $record): ?string => self::gradeLabel($record->new_values ?? []))->placeholder('Cleared'),
                TextColumn::make('user.name')->label('Changed by')->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('school_year')->label('School year')
                    ->options(fn (): array => SchoolYear::query()->orderByDesc('starts_on')->pluck('name', 'id')->all())
                    ->query(fn (Builder $query, array $data): Builder => $this->filterByTerm($query, 'school_year_id', $data['value'] ?? null)),
                SelectFilter::make('semester')->options(TermType::class)
                    ->query(fn (Builder $query, array $data): Builder => $this->filterByTerm($query, 'type', $data['value'] ?? null)),
                $this->dateRangeFilter(),
            ])
            ->emptyStateHeading('No matching final grade changes');
    }

    private function filterByTerm(Builder $query, string $column, string|int|null $value): Builder
    {
        return $query->when(filled($value), fn (Builder $audits): Builder => $audits->whereHasMorph('auditable', EnrollmentSubject::class,
            fn (Builder $subjects): Builder => $subjects->whereHas('enrollment', fn (Builder $enrollments): Builder => $enrollments
                ->withTrashed()->whereHas('term', fn (Builder $terms): Builder => $terms->where($column, $value)))));
    }

    /** @param  array<string, mixed>  $snapshot */
    private static function gradeLabel(array $snapshot): ?string
    {
        $grade = $snapshot['final_grade'] ?? null;
        if (is_numeric($grade)) {
            return number_format((float) $grade, 2);
        }

        return SubjectRemark::tryFrom((string) ($snapshot['remark'] ?? ''))?->getLabel();
    }
}
