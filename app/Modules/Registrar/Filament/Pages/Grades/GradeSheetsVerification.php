<?php

namespace App\Modules\Registrar\Filament\Pages\Grades;

use App\Modules\HR\Models\Employee;
use App\Modules\Registrar\Enums\GradeSheetStatus;
use App\Modules\Registrar\Enums\SubjectRemark;
use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Registrar\Models\GradeSheet;
use App\Modules\Registrar\Models\Section;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Models\Term;
use App\Modules\Registrar\Services\GradeSheetService;
use App\Modules\Registrar\Services\GradingService;
use App\Support\Forms\YearSemesterPicker;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section as SchemaSection;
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
 * Grades > Grade Sheets Verification, per employee like the old system's Grade Sheets page: Term (school year and
 * semester) and Employee ID (search the faculty by ID or name), then Proceed (picking them loads too). Section
 * Handled and Subject Handled list only that instructor's classes of the term (Class programs); the class panel shows
 * the instructor, subject title, room, location and schedule, and "List of students with grade encoded" each
 * student's ID, name, course, year, credit earned, every period's grade, the final grade and remarks. The registrar
 * verifies the class's grades as a whole, all periods at once and only once every period is encoded (students see a
 * period once it is released) or removes the verification; View /
 * Print Final Grade Sheet prints the class's grade sheet.
 */
class GradeSheetsVerification extends GradesPage implements HasTable
{
    use InteractsWithTable;

    protected static ?int $navigationSort = 60;

    protected static ?string $navigationLabel = 'Grade Sheets Verification';

    protected static ?string $title = 'Grade Sheets Verification';

    protected static ?string $slug = 'grades/verification';

    protected static array $permissions = ['registrar.verify_grades'];

    /** @var array<string, mixed> */
    public ?array $data = [];

    /** The instructor found by Proceed (an employee with classes in the term). */
    #[Locked]
    public ?int $instructorId = null;

    public function mount(): void
    {
        $term = Term::current();
        $this->form->fill(['term_id' => $term?->id, YearSemesterPicker::yearField('term_id') => $term?->schoolYear?->name]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            SchemaSection::make()->columns(['default' => 1, 'md' => 3])->schema([
                ...YearSemesterPicker::tap(YearSemesterPicker::make('term_id', YearSemesterPicker::terms(), 'Term'),
                    fn (Select $term) => $term->required()->live()->afterStateUpdated(fn () => $this->proceed(quiet: true))),
                Select::make('employee_id')->label('Employee ID')->required()
                    ->placeholder('Search by employee ID or name')
                    ->searchable()
                    ->live()
                    ->getSearchResultsUsing(fn (string $search) => Employee::query()
                        ->where(fn (Builder $q) => $q->where('employee_no', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%")
                            ->orWhere('first_name', 'like', "%{$search}%"))
                        ->orderBy('last_name')->limit(20)->get()
                        ->mapWithKeys(fn (Employee $e) => [$e->id => self::employeeLabel($e)]))
                    ->getOptionLabelUsing(fn ($value) => ($e = Employee::find($value)) ? self::employeeLabel($e) : null)
                    ->afterStateUpdated(fn () => $this->proceed(quiet: true)),
                Actions::make([
                    Action::make('proceed')->label('Proceed')->icon(Heroicon::OutlinedMagnifyingGlass)->action(fn () => $this->proceed()),
                ])->verticallyAlignEnd(),
            ]),
            SchemaSection::make()->columns(['default' => 1, 'md' => 2])
                ->visible(fn () => $this->instructorId !== null)
                ->schema([
                    Select::make('section_id')->label('Section Handled')->live()->searchable()
                        ->placeholder('Select a section')
                        ->options(fn () => $this->sectionOptions())
                        ->afterStateUpdated(function () {
                            $this->data['subject_id'] = null;
                            $this->chooseSubject();
                        }),
                    Select::make('subject_id')->label('Subject Handled')->live()->searchable()
                        ->placeholder('Select a subject')
                        ->options(fn () => $this->subjectOptions())
                        ->disabled(fn () => blank($this->data['section_id'] ?? null))
                        ->afterStateUpdated(fn () => $this->chooseSubject()),
                ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedSchema::make('form'),
            View::make('registrar::grades.class-details')
                ->visible(fn () => $this->classChosen())
                ->viewData(fn () => [
                    'schedules' => app(GradeSheetService::class)->classSchedules($this->data['term_id'], $this->data['section_id'], $this->data['subject_id']),
                    'section' => Section::find($this->data['section_id']),
                    'subject' => Subject::find($this->data['subject_id']),
                ]),
            Group::make([EmbeddedTable::make()])
                ->extraAttributes(['class' => 'faculty-grade-roster'])
                ->visible(fn () => $this->classChosen()),
        ]);
    }

    /**
     * Find the employee's classes in the term. $quiet: called as the term or employee is picked, so a missing choice
     * isn't reported.
     */
    public function proceed(bool $quiet = false): void
    {
        $this->instructorId = null;
        $this->data['section_id'] = $this->data['subject_id'] = null;
        $this->resetTable();
        $employee = ($id = $this->data['employee_id'] ?? null) ? Employee::find($id) : null;
        $termId = $this->data['term_id'] ?? null;
        if ($employee === null || ! $termId) {
            if (! $quiet) {
                Notification::make()->warning()->title('Search the employee and choose the term')->send();
            }

            return;
        }

        if (! ClassSchedule::query()->where('term_id', $termId)->where('instructor_id', $employee->id)->exists()) {
            Notification::make()->danger()->title("{$employee->full_name} handles no classes in that term")->send();

            return;
        }

        $this->instructorId = $employee->id;
        $sections = $this->sectionOptions();
        if (count($sections) === 1) {
            $this->data['section_id'] = array_key_first($sections);
            $subjects = $this->subjectOptions();
            $this->data['subject_id'] = count($subjects) === 1 ? array_key_first($subjects) : null;
            $this->chooseSubject();
        }
    }

    /** "List of students with grade encoded": the class's students and their grades for every period. */
    public function table(Table $table): Table
    {
        return $table->query(fn (): Builder => $this->classChosen()
            ? app(GradeSheetService::class)->classLines($this->data['term_id'], $this->data['section_id'], $this->data['subject_id'])
            : EnrollmentSubject::query()->whereKey(0))
            ->heading('List of students with grade encoded')
            ->description(fn () => $this->sheetStatus())
            ->paginated(false)
            ->striped()
            ->emptyStateHeading('No students in this class')
            ->columns([
                TextColumn::make('number')->label('SL. #')->rowIndex(),
                TextColumn::make('enrollment.student.student_no')->label('Student ID'),
                TextColumn::make('enrollment.student.full_name')->label('Student Name')->wrap()
                    ->formatStateUsing(fn (string $state) => mb_strtoupper($state)),
                TextColumn::make('enrollment.program.code')->label('Course')->placeholder('—'),
                TextColumn::make('enrollment.gradeLevel.name')->label('Year'),
                TextColumn::make('credits')->label('Credit Earned')->alignCenter()->placeholder('—')
                    ->state(fn (EnrollmentSubject $line): ?string => $line->final_grade === null ? null
                        : number_format($line->remark === SubjectRemark::Passed ? $line->unitsEnrolled() : 0, 1)),
                ...collect($this->periods())->map(fn (string $label, string $period) => TextColumn::make("grade_{$period}")->label($label)
                    ->alignCenter()->placeholder('—')
                    ->state(fn (EnrollmentSubject $line): ?string => ($g = $line->gradeFor($period)?->grade) !== null
                        ? GradingService::number((float) $g) : null))->values()->all(),
                TextColumn::make('final_grade')->label('Final Grade')->alignCenter()->placeholder('—')
                    ->formatStateUsing(fn ($state) => GradingService::number((float) $state)),
                TextColumn::make('remark')->label('Remarks')->alignCenter()->placeholder('—')
                    ->formatStateUsing(fn ($state) => $state?->getLabel()),
            ])
            ->headerActions([
                Action::make('print')
                    ->label('View/Print Final Grade Sheet')
                    ->icon(Heroicon::OutlinedPrinter)
                    ->color('gray')
                    ->url(fn () => route('documents.final-grade-sheet', [$this->data['term_id'], $this->data['section_id'], $this->data['subject_id']]), shouldOpenInNewTab: true),
                Action::make('verify')
                    ->label('Verify grade sheet')
                    ->icon(Heroicon::OutlinedCheckBadge)
                    ->color('success')
                    ->visible(fn () => $this->sheet() !== null && $this->status() !== GradeSheetStatus::Verified)
                    ->disabled(fn () => $this->missingPeriodGrades() !== [])
                    ->tooltip(fn () => $this->missingPeriodGrades() !== [] ? 'Every period\'s grades must be encoded first.' : null)
                    ->requiresConfirmation()
                    ->modalDescription('All the periods\' grades of this class become final: students see each period once it is released (Grade Releasing). Later changes go through Grade Modification.')
                    ->action(fn () => $this->run(fn () => app(GradeSheetService::class)->verify($this->sheet(), auth()->user()), 'Grade sheet verified')),
                Action::make('removeVerification')
                    ->label('Remove verification')
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->visible(fn () => $this->sheet() !== null && $this->status() === GradeSheetStatus::Verified)
                    ->requiresConfirmation()
                    ->modalHeading('Remove the verification of this grade sheet?')
                    ->modalDescription('It goes back to For verification and students no longer see these grades until it is verified again.')
                    ->action(fn () => $this->run(fn () => app(GradeSheetService::class)->removeVerification($this->sheet()), 'Verification removed')),
            ]);
    }

    private static function employeeLabel(Employee $employee): string
    {
        return trim(($employee->employee_no ? "{$employee->employee_no} - " : '').$employee->full_name);
    }

    /** @return array<int, string> the instructor's sections of the term */
    private function sectionOptions(): array
    {
        if ($this->instructorId === null) {
            return [];
        }

        return Section::query()
            ->whereIn('id', $this->classes()->select('section_id'))
            ->orderBy('name')->get()
            ->mapWithKeys(fn (Section $s) => [$s->id => $s->name])->all();
    }

    /** @return array<int, string> the instructor's subjects in the chosen section */
    private function subjectOptions(): array
    {
        $sectionId = $this->data['section_id'] ?? null;
        if ($this->instructorId === null || blank($sectionId)) {
            return [];
        }

        return Subject::query()
            ->whereIn('id', $this->classes()->where('section_id', $sectionId)->select('subject_id'))
            ->orderBy('code')->get()
            ->mapWithKeys(fn (Subject $s) => [$s->id => "{$s->code} · {$s->name}"])->all();
    }

    /** @return Builder<ClassSchedule> */
    private function classes(): Builder
    {
        return ClassSchedule::query()->where('term_id', $this->data['term_id'] ?? 0)->where('instructor_id', $this->instructorId ?? 0);
    }

    private function chooseSubject(): void
    {
        $this->resetTable();
    }

    private function classChosen(): bool
    {
        return $this->instructorId !== null && filled($this->data['term_id'] ?? null)
            && isset($this->sectionOptions()[$this->data['section_id'] ?? ''])
            && isset($this->subjectOptions()[$this->data['subject_id'] ?? '']);
    }

    /** @return array<string, string> the grading periods of the chosen section's department */
    private function periods(): array
    {
        $section = filled($this->data['section_id'] ?? null) ? Section::query()->with('gradeLevel')->find($this->data['section_id']) : null;

        return $section ? app(GradingService::class)->periods($section->gradeLevel->department, $section->school_year_id) : [];
    }

    /** A grade sheet of the class (its periods are submitted and verified together); none before any grade. */
    private function sheet(): ?GradeSheet
    {
        return $this->classChosen()
            ? GradeSheet::query()->with(['submitter', 'verifier'])->where([
                'term_id' => $this->data['term_id'], 'section_id' => $this->data['section_id'], 'subject_id' => $this->data['subject_id'],
            ])->orderByDesc('verified_at')->orderByDesc('submitted_at')->orderBy('id')->first()
            : null;
    }

    private function status(): ?GradeSheetStatus
    {
        $sheet = $this->sheet();

        return $sheet ? app(GradeSheetService::class)->classStatus($sheet) : null;
    }

    private function sheetStatus(): ?string
    {
        $sheet = $this->sheet();
        if ($sheet === null) {
            return 'No grades encoded yet.';
        }
        $status = match ($this->status()) {
            GradeSheetStatus::Verified => 'Verified'.($sheet->verifier ? " by {$sheet->verifier->name}" : '').($sheet->verified_at ? ' on '.$sheet->verified_at->format('M j, Y g:i A') : ''),
            GradeSheetStatus::Submitted => 'For verification'.($sheet->submitter ? ", submitted by {$sheet->submitter->name}" : '').($sheet->submitted_at ? ' on '.$sheet->submitted_at->format('M j, Y g:i A') : ''),
            GradeSheetStatus::Returned => "Returned to the teacher: {$sheet->return_reason}",
            default => 'Encoding: the teacher has not finished every period yet',
        };
        $text = "Grade sheet: {$status}.";
        if ($this->status() !== GradeSheetStatus::Verified && ($missing = $this->missingPeriodGrades()) !== []) {
            $text .= ' Not ready to verify: no grade yet for '.collect($missing)->map(fn (int $count, string $label) => "{$label} ({$count})")->implode(', ').'.';
        }

        return $text;
    }

    /**
     * Students still without a grade per period; the class is verified only when every period is graded.
     *
     * @return array<string, int>
     */
    private function missingPeriodGrades(): array
    {
        $sheet = $this->sheet();

        return $sheet ? app(GradeSheetService::class)->missingPeriodGrades($sheet) : [];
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
