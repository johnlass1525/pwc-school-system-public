<?php

namespace App\Modules\Registrar\Filament\Pages\Graduates;

use App\Modules\Registrar\Enums\EnrollmentStatus;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\Term;
use App\Modules\Registrar\Services\GraduationService;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Graduates > Candidates for Graduation: students enrolled in the last year level of their curriculum (College,
 * Senior High) and not yet graduated from it, with their curriculum standing from the checklist: Ready to graduate
 * (every subject passed), Candidate (the rest are being taken this term) or Deficient. Ready students are recorded
 * as graduates here, one at a time or selected together. Printing it gives the records of candidates for graduation.
 */
class CandidatesForGraduation extends GraduatesReport
{
    protected static ?string $title = 'Candidates for Graduation';

    protected static ?string $slug = 'graduates/candidates';

    /** @var array<int, array{status: string, totals: array<string, mixed>}> enrollment id => standing, this request */
    private array $standing = [];

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => Enrollment::query()->with(['student', 'program', 'gradeLevel', 'term'])->where('status', EnrollmentStatus::Enrolled))
            ->defaultSort('program_id')
            ->paginated([15, 30, 50, 100])->defaultPaginationPageOption(30)
            ->emptyStateHeading('No candidates')
            ->emptyStateDescription('Only students enrolled in the last year level of their curriculum (College and Senior High) are listed.')
            ->columns([
                TextColumn::make('student.student_no')->label('Student ID')->searchable(),
                TextColumn::make('student.last_name')->label('Name')->state(fn (Enrollment $record) => $record->student->full_name)
                    ->searchable(['last_name', 'first_name']),
                TextColumn::make('program.code')->label('Course / strand')->placeholder('-'),
                TextColumn::make('gradeLevel.name')->label('Year level'),
                TextColumn::make('units_required')->label('Units required')->alignEnd()
                    ->state(fn (Enrollment $record) => $this->totals($record)['units_required']),
                TextColumn::make('units_earned')->label('Units earned')->alignEnd()
                    ->state(fn (Enrollment $record) => $this->totals($record)['units_earned']),
                TextColumn::make('units_in_progress')->label('Units being taken')->alignEnd()
                    ->state(fn (Enrollment $record) => $this->totals($record)['units_in_progress']),
                TextColumn::make('remaining')->label('Subjects left')->alignEnd()
                    ->state(fn (Enrollment $record) => $this->totals($record)['remaining']),
                TextColumn::make('standing')->label('Status')->badge()
                    ->state(fn (Enrollment $record) => $this->standing($record)['status'])
                    ->color(fn (string $state) => match ($state) {
                        GraduationService::READY => 'success',
                        GraduationService::CANDIDATE => 'info',
                        default => 'danger',
                    }),
            ])
            ->filters([
                static::schoolYearFilter('term'),
                static::semesterFilter('term')->default(fn () => Term::current()?->type->value),
                static::programFilter(),
                // Last: it checks the curricula of the enrollments the other filters leave.
                SelectFilter::make('show')->label('Show')
                    ->options([
                        'candidates' => 'Candidates and ready to graduate',
                        GraduationService::READY => 'Ready to graduate',
                        GraduationService::DEFICIENT => 'Deficient',
                        'all' => 'All in their last year level',
                    ])
                    ->default('candidates')
                    ->selectablePlaceholder(false)
                    ->query(fn (Builder $query, array $data) => $query->whereKey($this->standingIds(clone $query, $data['value'] ?? 'candidates'))),
            ])
            ->recordActions([
                Action::make('checklist')->label('Checklist')->icon(Heroicon::OutlinedClipboardDocumentList)->color('gray')
                    ->url(fn (Enrollment $record) => route('documents.checklist', $record->student_id), shouldOpenInNewTab: true),
                Action::make('graduate')->label('Graduate')->icon(Heroicon::OutlinedAcademicCap)
                    ->visible(fn (Enrollment $record) => static::canRecord() && $this->standing($record)['status'] === GraduationService::READY)
                    ->modalHeading(fn (Enrollment $record) => "Record {$record->student->full_name} as a graduate")
                    ->modalDescription('Every subject of the curriculum is passed. The student\'s status becomes Graduated.')
                    ->fillForm(fn (Enrollment $record) => ['graduated_on' => ($record->term->ends_on ?? now())->toDateString()])
                    ->schema(static::graduationFields())
                    ->action(function (Enrollment $record, array $data, Action $action) {
                        abort_unless(static::canRecord(), 403);
                        try {
                            $this->graduations()->graduate($record->student, [...$data, 'term_id' => $record->term_id], auth()->user());
                        } catch (ValidationException $e) {
                            Notification::make()->danger()->title('Not recorded')->body(collect($e->errors())->flatten()->first())->send();
                            $action->halt();
                        }
                        Notification::make()->success()->title("{$record->student->full_name} recorded as a graduate")->send();
                    }),
            ])
            ->toolbarActions([
                BulkAction::make('graduateSelected')->label('Graduate selected')->icon(Heroicon::OutlinedAcademicCap)
                    ->visible(fn () => static::canRecord())
                    ->modalDescription('Records the selected students who are ready to graduate (every subject passed); the others are skipped.')
                    ->schema(static::graduationFields())
                    ->action(function (Collection $records, array $data) {
                        abort_unless(static::canRecord(), 403);
                        $recorded = 0;
                        $skipped = [];
                        foreach ($records as $record) {
                            try {
                                $this->graduations()->graduate($record->student, [...$data, 'term_id' => $record->term_id], auth()->user());
                                $recorded++;
                            } catch (ValidationException) {
                                $skipped[] = $record->student->full_name;
                            }
                        }
                        Notification::make()->success()->title("{$recorded} recorded as graduates")
                            ->body($skipped ? 'Skipped (not ready): '.implode(', ', $skipped) : null)->send();
                    }),
            ]);
    }

    /** @return array<string, mixed> */
    private function totals(Enrollment $record): array
    {
        return $this->standing($record)['totals'];
    }

    /** @return array{status: string, totals: array<string, mixed>} */
    private function standing(Enrollment $record): array
    {
        if (! isset($this->standing[$record->id])) {
            $totals = $this->graduations()->totals($record->student);
            $this->standing[$record->id] = ['status' => $this->graduations()->status($totals), 'totals' => $totals];
        }

        return $this->standing[$record->id];
    }

    /** @return array<int, int> enrollment ids in the last year level with the standing asked for */
    private function standingIds(Builder $query, string $show): array
    {
        $rows = $this->graduations()->finalYearEnrollments(enrollments: $query->get());
        foreach ($rows as $id => $row) {
            $this->standing[$id] = ['status' => $row['status'], 'totals' => $row['totals']];
        }

        return $rows->filter(fn (array $row) => match ($show) {
            'candidates' => $row['status'] !== GraduationService::DEFICIENT,
            'all' => true,
            default => $row['status'] === $show,
        })->keys()->all();
    }
}
