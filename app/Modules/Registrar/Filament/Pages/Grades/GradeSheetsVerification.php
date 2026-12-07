<?php

namespace App\Modules\Registrar\Filament\Pages\Grades;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\GradeSheetStatus;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\GradeSheet;
use App\Modules\Registrar\Models\SchoolYear;
use App\Modules\Registrar\Services\GradeSheetService;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Grades > Grade Sheets Verification: the registrar checks the grades teachers encoded and submitted, then verifies
 * each grade sheet (students see it once its period is released on Grade Releasing) or returns it with the reason.
 */
class GradeSheetsVerification extends GradesPage implements HasTable
{
    use InteractsWithTable;

    protected static ?int $navigationSort = 60;

    protected static ?string $navigationLabel = 'Grade Sheets Verification';

    protected static ?string $title = 'Grade Sheets Verification';

    protected static ?string $slug = 'grades/verification';

    protected static array $permissions = ['registrar.verify_grades'];

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    private static function sheets(): GradeSheetService
    {
        return app(GradeSheetService::class);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => GradeSheet::query()->with(['section.gradeLevel', 'subject', 'term.schoolYear', 'submitter', 'verifier']))
            ->defaultSort('updated_at', 'desc')
            ->columns([
                TextColumn::make('section.name')->label('Section')->state(fn (GradeSheet $record) => $record->section->label)->searchable(),
                TextColumn::make('subject.code')->label('Subject')->description(fn (GradeSheet $record) => $record->subject->name)->searchable(['code', 'name']),
                TextColumn::make('period')->label('Period')->state(fn (GradeSheet $record) => self::sheets()->periodLabel($record)),
                TextColumn::make('instructor')->label('Instructor')->state(fn (GradeSheet $record) => self::sheets()->instructor($record))->placeholder('-'),
                TextColumn::make('graded')->label('Graded')->state(function (GradeSheet $record) {
                    $c = self::sheets()->counts($record);

                    return "{$c['graded']} / {$c['students']}";
                })->color(fn (GradeSheet $record) => self::sheets()->counts($record)['missing'] > 0 ? 'danger' : null),
                TextColumn::make('status')->badge()->description(fn (GradeSheet $record) => $record->status === GradeSheetStatus::Returned ? $record->return_reason : null),
                TextColumn::make('submitted_at')->label('Submitted')->dateTime('M j, Y g:i A')->description(fn (GradeSheet $record) => $record->submitter?->name)->placeholder('-')->sortable(),
                TextColumn::make('verified_at')->label('Verified')->dateTime('M j, Y g:i A')->description(fn (GradeSheet $record) => $record->verifier?->name)->placeholder('-')->sortable()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('school_year')->label('School year')
                    ->options(fn () => SchoolYear::query()->orderByDesc('starts_on')->pluck('name', 'id')->all())
                    ->default(fn () => SchoolYear::current()?->id)
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null,
                        fn (Builder $q, $year) => $q->whereHas('term', fn (Builder $t) => $t->where('school_year_id', $year)))),
                SelectFilter::make('semester')->label('Semester')->options(TermType::class)
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null,
                        fn (Builder $q, $type) => $q->whereHas('term', fn (Builder $t) => $t->where('type', $type)))),
                SelectFilter::make('department')->label('Department')->options(Department::class)
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null,
                        fn (Builder $q, $department) => $q->whereHas('section.gradeLevel', fn (Builder $l) => $l->where('department', $department)))),
                SelectFilter::make('status')->options(GradeSheetStatus::class)->default(GradeSheetStatus::Submitted->value),
            ])
            ->recordActions([
                Action::make('view')
                    ->label('View grades')
                    ->icon(Heroicon::OutlinedEye)
                    ->color('gray')
                    ->modalHeading(fn (GradeSheet $record) => "{$record->subject->code} · {$record->section->label} · ".self::sheets()->periodLabel($record))
                    ->modalContent(fn (GradeSheet $record) => view('registrar::grades.sheet-grades', ['sheet' => $record, 'lines' => self::sheets()->lines($record)]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close'),
                Action::make('verify')
                    ->label('Verify')
                    ->icon(Heroicon::OutlinedCheckBadge)
                    ->color('success')
                    ->visible(fn (GradeSheet $record) => $record->status !== GradeSheetStatus::Verified)
                    ->requiresConfirmation()
                    ->modalDescription('The grades become final for this period: students see them once the period is released (Grade Releasing). Later changes go through Grade Modification.')
                    ->action(fn (GradeSheet $record) => $this->run(fn () => self::sheets()->verify($record, auth()->user()), 'Grade sheet verified')),
                Action::make('return')
                    ->label('Return')
                    ->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->color('danger')
                    ->visible(fn (GradeSheet $record) => $record->status !== GradeSheetStatus::Returned)
                    ->modalDescription('The teacher can correct the grades and submit again. A verified sheet is no longer shown to students.')
                    ->schema([Textarea::make('return_reason')->label('Reason')->required()->maxLength(255)])
                    ->action(fn (GradeSheet $record, array $data) => $this->run(fn () => self::sheets()->returnToTeacher($record, $data['return_reason']), 'Grade sheet returned to the teacher')),
                Action::make('print')
                    ->label('Final report')
                    ->icon(Heroicon::OutlinedPrinter)
                    ->color('gray')
                    ->url(fn (GradeSheet $record) => route('documents.final-grade-sheet', [$record->term_id, $record->section_id, $record->subject_id]), shouldOpenInNewTab: true),
            ])
            ->toolbarActions([
                BulkAction::make('verifySelected')
                    ->label('Verify selected')
                    ->icon(Heroicon::OutlinedCheckBadge)
                    ->color('success')
                    ->requiresConfirmation()
                    ->action(function (Collection $records) {
                        $done = 0;
                        $problems = [];
                        foreach ($records as $sheet) {
                            try {
                                self::sheets()->verify($sheet, auth()->user());
                                $done++;
                            } catch (ValidationException $e) {
                                $problems[] = "{$sheet->subject->code} {$sheet->section->name}: ".collect($e->errors())->flatten()->first();
                            }
                        }
                        Notification::make()->title("{$done} grade sheet(s) verified")
                            ->body($problems ? implode("\n", $problems) : null)
                            ->{$problems ? 'warning' : 'success'}()->send();
                    })
                    ->deselectRecordsAfterCompletion(),
            ])
            ->emptyStateHeading('No grade sheets')
            ->emptyStateDescription('Grade sheets appear once teachers encode grades. Change the status filter to see encoded, returned or verified sheets.');
    }

    /** Run a service call and show its result, or its rule error. */
    private function run(\Closure $call, string $success): void
    {
        try {
            $call();
            Notification::make()->success()->title($success)->send();
        } catch (ValidationException $e) {
            Notification::make()->danger()->title('Not done')->body(collect($e->errors())->flatten()->first())->send();
        }
    }
}
