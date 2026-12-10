<?php

namespace App\Modules\Registrar\Filament\Pages\RegistrarReports;

use App\Modules\Accounting\Filament\Pages\Assessment as AssessmentPage;
use App\Modules\Registrar\Enums\EnrollmentStatus;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\Term;
use App\Modules\Registrar\Services\ChangeOfSubjectsService;
use App\Modules\Registrar\Services\EnrollmentPrintService;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Registrar > ID Validation > Confirm Enrollment and Print Reg Form: the semester's enrolled students; Confirm marks
 * the enrollment confirmed and the student's ID validated for the semester (one at a time or selected ones), Undo
 * takes it back. Reg form prints the student's registration form (subjects, schedule, units); Assessment opens the
 * fees assessment when there is one. Confirming needs registrar.enroll.
 */
class ConfirmEnrollment extends RegistrarReport
{
    protected static ?string $title = 'Confirm Enrollment and Print Reg Form';

    protected static ?string $slug = 'id-validation';

    public static function canChange(): bool
    {
        return (bool) auth()->user()?->can('registrar.enroll');
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(Enrollment::query()->with(['student', 'program', 'gradeLevel', 'section', 'idValidator', 'assessment'])
                ->where('is_old_record', false)->where('status', EnrollmentStatus::Enrolled->value))
            ->heading('Enrolled students')
            ->defaultSort('id', 'desc')
            ->paginated([15, 30, 50, 100])->defaultPaginationPageOption(30)
            ->columns([
                TextColumn::make('student.student_no')->label('Student ID')->searchable(),
                TextColumn::make('student.last_name')->label('Name')->state(fn (Enrollment $record) => $record->student->full_name)
                    ->searchable(['last_name', 'first_name']),
                TextColumn::make('program.code')->label('Course / strand')->placeholder('-'),
                TextColumn::make('gradeLevel.name')->label('Year level'),
                TextColumn::make('section.name')->label('Section')->placeholder('-'),
                TextColumn::make('assessed')->label('Assessed')->badge()
                    ->state(fn (Enrollment $record) => $record->assessment ? 'Assessed' : 'Not yet')
                    ->color(fn (string $state) => $state === 'Assessed' ? 'success' : 'gray'),
                TextColumn::make('id_validated_at')->label('Confirmed / ID validated')->dateTime('M j, Y g:i A')->placeholder('Not yet')
                    ->description(fn (Enrollment $record) => $record->idValidator?->name),
            ])
            ->filters([
                static::schoolYearFilter('term'),
                static::semesterFilter('term')->default(fn () => Term::current()?->type->value),
                static::programFilter(),
                static::levelFilter(),
                TernaryFilter::make('confirmed')->label('Confirmed')
                    ->queries(true: fn (Builder $query) => $query->whereNotNull('id_validated_at'), false: fn (Builder $query) => $query->whereNull('id_validated_at')),
            ])
            ->recordActions([
                Action::make('confirm')->label('Confirm')->icon(Heroicon::OutlinedCheckBadge)->color('success')
                    ->visible(fn (Enrollment $record) => static::canChange() && $record->id_validated_at === null)
                    ->action(function (Enrollment $record) {
                        abort_unless(static::canChange(), 403);
                        $record->update(['id_validated_at' => now(), 'id_validated_by' => auth()->id()]);
                        Notification::make()->success()->title('Enrollment confirmed')->body($record->student->full_name)->send();
                    }),
                Action::make('undo')->label('Undo')->icon(Heroicon::OutlinedArrowUturnLeft)->color('gray')
                    ->visible(fn (Enrollment $record) => static::canChange() && $record->id_validated_at !== null)
                    ->requiresConfirmation()
                    ->action(function (Enrollment $record) {
                        abort_unless(static::canChange(), 403);
                        $record->update(['id_validated_at' => null, 'id_validated_by' => null]);
                        Notification::make()->success()->title('Confirmation undone')->send();
                    }),
                Action::make('regForm')->label('Reg form')->icon(Heroicon::OutlinedPrinter)->color('gray')
                    ->action(fn (Enrollment $record) => $this->printRegForm($record)),
                Action::make('assessment')->label('Assessment')->icon(Heroicon::OutlinedBanknotes)->color('gray')
                    ->visible(fn (Enrollment $record) => $record->assessment !== null && AssessmentPage::canAccess())
                    ->url(fn (Enrollment $record) => route('fees-documents.assessment', $record), shouldOpenInNewTab: true),
            ])
            ->toolbarActions([
                BulkAction::make('confirmSelected')->label('Confirm selected')->icon(Heroicon::OutlinedCheckBadge)
                    ->visible(fn () => static::canChange())
                    ->requiresConfirmation()
                    ->action(function (Collection $records) {
                        abort_unless(static::canChange(), 403);
                        $pending = $records->whereNull('id_validated_at');
                        $pending->each(fn (Enrollment $e) => $e->update(['id_validated_at' => now(), 'id_validated_by' => auth()->id()]));
                        Notification::make()->success()->title("{$pending->count()} enrollment(s) confirmed")->send();
                    })
                    ->deselectRecordsAfterCompletion(),
            ]);
    }

    private function printRegForm(Enrollment $enrollment): void
    {
        $enrollment->loadMissing(['student', 'term', 'program', 'gradeLevel', 'section']);
        $url = route('documents.enrollment-report', app(EnrollmentPrintService::class)->remember([
            'title' => 'Registration Form',
            'subtitle' => $enrollment->term->name,
            'view' => 'registrar::change-of-subjects.load',
            'landscape' => true,
            'data' => [
                'rows' => app(ChangeOfSubjectsService::class)->loadRows($enrollment),
                'student' => [
                    'name' => $enrollment->student->full_name, 'no' => $enrollment->student->student_no, 'term' => $enrollment->term->name,
                    'course' => $enrollment->program ? "{$enrollment->program->code} - {$enrollment->program->name}" : '-',
                    'level' => (string) $enrollment->gradeLevel?->name, 'section' => $enrollment->section?->name ?? '-',
                ],
            ],
        ]));
        $this->js('window.open('.json_encode($url).', "_blank")');
        Notification::make()->success()->title('Registration form ready')
            ->actions([Action::make('open')->label('Open PDF')->url($url, shouldOpenInNewTab: true)])->send();
    }
}
