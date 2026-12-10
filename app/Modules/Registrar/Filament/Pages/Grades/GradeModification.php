<?php

namespace App\Modules\Registrar\Filament\Pages\Grades;

use App\Modules\Registrar\Enums\SubjectRemark;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Registrar\Models\GradeModification as GradeModificationLog;
use App\Modules\Registrar\Models\GradeSheet;
use App\Modules\Registrar\Models\Term;
use App\Modules\Registrar\Services\GradeSheetService;
use App\Modules\Registrar\Services\GradingService;
use App\Modules\Students\Models\Student;
use App\Support\Forms\EmployeePicker;
use App\Support\Forms\YearSemesterPicker;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

/**
 * Grades > Grade Modification, like the old system's screen: Student ID (search by ID or name) and School Year /
 * Term; picking them (or Proceed) loads the student. Shows the student's message (their entry remarks), name, course /
 * major and year, and "Grades for <school year>" with each subject's code, title, credit earned, instructor, every
 * period's grade (Prelim, Midterm and Final; the quarters), final grade and remarks, and Edit to change any of the
 * subject's period grades at once (with the reason and who approved it). Every change is listed with the old and new
 * grade; the final grade is recomputed.
 */
class GradeModification extends GradesPage implements HasTable
{
    use InteractsWithTable;

    protected static ?int $navigationSort = 70;

    protected static ?string $navigationLabel = 'Grade Modification';

    protected static ?string $title = 'Grade Modification';

    protected static ?string $slug = 'grades/modification';

    protected static array $permissions = ['registrar.verify_grades'];

    /** @var array<string, mixed> */
    public ?array $data = [];

    /** The enrollment found by Proceed. */
    #[Locked]
    public ?int $enrollmentId = null;

    public function mount(): void
    {
        $term = Term::current();
        $this->form->fill(['term_id' => $term?->id, YearSemesterPicker::yearField('term_id') => $term?->schoolYear?->name]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make()->columns(['default' => 1, 'md' => 3])->schema([
                // Search by student ID or name; picking the student loads their grades for the school year / term.
                self::studentSelect()->label('Student ID')->required()
                    ->afterStateUpdated(fn () => $this->proceed(quiet: true)),
                ...YearSemesterPicker::tap(YearSemesterPicker::make('term_id', YearSemesterPicker::terms(), 'Term'),
                    fn (Select $term) => $term->required()->live()->afterStateUpdated(fn () => $this->proceed(quiet: true))),
                Actions::make([
                    Action::make('proceed')->label('Proceed')->icon(Heroicon::OutlinedMagnifyingGlass)->action(fn () => $this->proceed()),
                ])->verticallyAlignEnd(),
            ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedSchema::make('form'),
            View::make('registrar::grades.modification-student')
                ->visible(fn () => $this->enrollment() !== null)
                ->viewData(fn () => ['enrollment' => $this->enrollment()]),
            Group::make([EmbeddedTable::make()])->visible(fn () => $this->enrollment() !== null),
            View::make('registrar::grades.modification')
                ->visible(fn () => $this->enrollment() !== null)
                ->viewData(fn () => $this->logData()),
        ]);
    }

    /**
     * Load the chosen student's enrollment in the school year / term. $quiet: called as the student or term is picked,
     * so a missing choice isn't reported.
     */
    public function proceed(bool $quiet = false): void
    {
        $this->enrollmentId = null;
        $this->resetTable();
        $student = ($id = $this->data['student_id'] ?? null) ? Student::find($id) : null;
        $termId = $this->data['term_id'] ?? null;
        if ($student === null || ! $termId) {
            if (! $quiet) {
                Notification::make()->warning()->title('Search the student and choose the school year / term')->send();
            }

            return;
        }

        $enrollment = Enrollment::query()->where('student_id', $student->id)->where('term_id', $termId)->latest('id')->first();
        if ($enrollment === null) {
            Notification::make()->danger()->title("{$student->full_name} has no enrollment in that school year / term")->send();

            return;
        }

        $this->enrollmentId = $enrollment->id;
        $this->resetTable();
    }

    /** "Grades for <school year>": the enrollment's subjects (not dropped). */
    public function table(Table $table): Table
    {
        return $table->query(fn (): Builder => EnrollmentSubject::query()
            ->where('enrollment_id', $this->enrollmentId ?? 0)
            ->where(fn ($q) => $q->whereNull('remark')->orWhereNotIn('remark', SubjectRemark::dropped()))
            ->with(['subject', 'grades', 'enrollment.term.schoolYear', 'enrollment.gradeLevel']))
            ->heading(fn () => ($e = $this->enrollment()) ? "Grades for {$e->term->schoolYear->name} · {$e->term->type->getLabel()}" : 'Grades')
            ->paginated(false)
            ->striped()
            ->columns([
                TextColumn::make('subject.code')->label('Subject Code'),
                TextColumn::make('subject.name')->label('Subject Name/Description')->wrap(),
                TextColumn::make('credits')->label('Credit Earned')->placeholder('—')
                    ->state(fn (EnrollmentSubject $line): ?string => $line->final_grade === null ? null
                        : number_format($line->remark === SubjectRemark::Passed ? $line->unitsEnrolled() : 0, 1)),
                TextColumn::make('instructor')->label('Instructor')->placeholder('—')
                    ->state(fn (EnrollmentSubject $line): ?string => app(GradeSheetService::class)->instructor(new GradeSheet([
                        'term_id' => $line->enrollment->term_id, 'section_id' => $line->effectiveSectionId(), 'subject_id' => $line->subject_id,
                    ]))),
                ...collect($this->periods())->map(fn (string $label, string $period) => TextColumn::make("grade_{$period}")->label($label)
                    ->alignCenter()->placeholder('—')
                    ->state(fn (EnrollmentSubject $line): ?string => ($g = $line->gradeFor($period)?->grade) !== null
                        ? GradingService::number((float) $g) : null))->values()->all(),
                TextColumn::make('final_grade')->label('Final Grade')->alignCenter()->placeholder('—')
                    ->formatStateUsing(fn ($state) => GradingService::number((float) $state)),
                TextColumn::make('remark')->label('Remarks')->alignCenter()->placeholder('—')
                    ->formatStateUsing(fn ($state) => $state?->getLabel()),
            ])
            ->recordActions([$this->editAction()]);
    }

    /** Edit: change any of the row's period grades at once, with the reason and who approved it. */
    private function editAction(): Action
    {
        return Action::make('edit')
            ->label('Edit')
            ->icon(Heroicon::OutlinedPencilSquare)
            ->visible(fn () => $this->periods() !== [])
            ->modalHeading(fn (EnrollmentSubject $line) => "{$line->subject->code} {$line->subject->name}")
            ->modalDescription(fn () => trim('Change any period\'s grade. Each change is logged with the reason and saved to the audit log; the final grade is recomputed. '
                .(($e = $this->enrollment()) ? app(GradingService::class)->scaleHint($e->gradeLevel->department, $e->term->school_year_id) : '')))
            ->modalSubmitActionLabel('Save grades')
            ->fillForm(fn (EnrollmentSubject $line) => ['grades' => collect($this->periods())
                ->map(fn (string $label, string $period) => ($g = $line->gradeFor($period)?->grade) !== null ? GradingService::number((float) $g) : null)->all()])
            ->schema(fn () => [
                Grid::make(['default' => 1, 'sm' => min(4, max(1, count($this->periods())))])->schema(collect($this->periods())
                    ->map(fn (string $label, string $period) => TextInput::make("grades.{$period}")->label($label)->numeric())
                    ->values()->all()),
                Textarea::make('reason')->required()->maxLength(255)->placeholder('e.g. INC completed, encoding error'),
                EmployeePicker::make('approved_by'),
            ])
            ->action(function (EnrollmentSubject $line, array $data, Schema $schema) {
                abort_unless(auth()->user()?->can('registrar.verify_grades') && $line->enrollment_id === $this->enrollmentId, 403);
                $grades = array_intersect_key((array) ($data['grades'] ?? []), $this->periods());
                try {
                    $changed = app(GradeSheetService::class)->modifyPeriods($line, $grades, $data['reason'], $data['approved_by'] ?? null, auth()->user());
                } catch (ValidationException $e) {
                    throw ValidationException::withMessages(collect($e->errors())
                        ->mapWithKeys(fn (array $messages, string $key) => [$schema->getStatePath().'.'.$key => $messages])->all());
                }
                $this->flushCachedTableRecords();
                Notification::make()->success()->title($changed ? 'Grades modified' : 'No grade was changed')->send();
            });
    }

    private function enrollment(): ?Enrollment
    {
        return $this->enrollmentId
            ? Enrollment::query()->with(['student', 'program', 'gradeLevel', 'term.schoolYear'])->find($this->enrollmentId)
            : null;
    }

    /** @return array<string, string> */
    private function periods(): array
    {
        $e = $this->enrollment();

        return $e ? app(GradingService::class)->periods($e->gradeLevel->department, $e->term->school_year_id) : [];
    }

    /** @return array<string, mixed> the changes made to the enrollment's grades */
    private function logData(): array
    {
        return [
            'periods' => $this->periods(),
            'log' => GradeModificationLog::query()->with(['enrollmentSubject.subject', 'modifier'])
                ->whereHas('enrollmentSubject', fn ($q) => $q->where('enrollment_id', $this->enrollmentId ?? 0))->latest('id')->get(),
        ];
    }
}
