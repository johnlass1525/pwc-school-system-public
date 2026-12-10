<?php

namespace App\Modules\Registrar\Filament\Pages;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\CurriculumSubject;
use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Registrar\Models\GradeLevel;
use App\Modules\Registrar\Services\CrossEnroleeGradeService;
use App\Modules\Registrar\Services\OldStudentRecordService;
use App\Modules\Students\Models\Student;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Registrar > Cross-Enrolee Grade Encoding (old system's CROSS-ENROLEE STUDENT DATA MANAGEMENT): pick a student by ID
 * or name to see their name and Course/Major (curriculum year), then encode a subject taken at another school: the
 * school, school year, term, year level, the curriculum subject it credits (with the code and title used at that school
 * when they differ), units credited, final grade and remark. Below: the student's cross-enrolled subjects, where a wrong
 * one can be removed. Listed in the sidebar by RegistrarMenu.
 */
class CrossEnroleeGradeEncoding extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|UnitEnum|null $navigationGroup = 'Registrar';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'Cross-Enrolee Student Data Management';

    protected ?string $subheading = "Encoding of old student's academic records";

    protected static ?string $slug = 'cross-enrolee-grade-encoding';

    protected string $view = 'registrar::cross-enrolee-grade-encoding';

    #[Url(as: 'student')]
    public ?int $studentId = null;

    /** @var array<string, mixed> */
    public ?array $data = [];

    /** @var array<string, mixed> */
    public ?array $entry = [];

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class) && (bool) auth()->user()?->can('registrar.view')
            && (bool) auth()->user()?->can('registrar.documents');
    }

    public function mount(): void
    {
        $this->form->fill(['student_id' => $this->studentId]);
        $this->resetEntry();
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make()->schema([
                Select::make('student_id')->label('Student ID')
                    ->placeholder('Search by student ID or name')
                    ->helperText('Only students with a curriculum are listed.')
                    ->searchable()
                    ->live()
                    ->getSearchResultsUsing(fn (string $search) => Student::query()->whereNotNull('curriculum_id')
                        ->where(fn (Builder $q) => $q->where('student_no', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%")->orWhere('first_name', 'like', "%{$search}%"))
                        ->orderBy('last_name')->limit(20)->get()
                        ->mapWithKeys(fn (Student $s) => [$s->id => "{$s->student_no} - {$s->full_name}"]))
                    ->getOptionLabelUsing(fn ($value) => ($s = Student::find($value)) ? "{$s->student_no} - {$s->full_name}" : null)
                    ->afterStateUpdated(function ($state) {
                        $this->studentId = $state ? (int) $state : null;
                        $this->resetEntry();
                        $this->resetTable();
                    }),
            ]),
        ]);
    }

    public function entryForm(Schema $schema): Schema
    {
        $year = fn (string $name, string $label) => TextInput::make($name)->label($label)->required()->integer()
            ->minValue(1950)->maxValue(now()->year + 1);

        return $schema->statePath('entry')->components([
            Section::make()->schema([
                TextInput::make('school')->label('School where subject is enrolled')->required()->maxLength(255)
                    ->datalist(fn () => app(CrossEnroleeGradeService::class)->schools()),
                Grid::make(['default' => 2, 'md' => 4])->schema([
                    $year('year_from', 'School year from')->live(onBlur: true)
                        ->afterStateUpdated(fn ($state, Set $set) => is_numeric($state) ? $set('year_to', (int) $state + 1) : null),
                    $year('year_to', 'to'),
                    Select::make('semester')->label('Term')->required()->selectablePlaceholder(false)
                        ->options(collect([TermType::FirstSemester, TermType::SecondSemester, TermType::Summer, TermType::FullYear])
                            ->mapWithKeys(fn (TermType $t) => [$t->value => $t->getLabel()])->all()),
                    Select::make('grade_level_id')->label('Year Level')->required()->live()
                        ->options(fn () => $this->levelOptions()),
                ]),
                Actions::make([
                    Action::make('viewResidency')->label('View residency status of student')->icon(Heroicon::OutlinedMagnifyingGlass)
                        ->link()->url(fn () => StudentCourseEvaluation::getUrl(['student' => $this->studentId]), shouldOpenInNewTab: true)
                        ->visible(fn () => StudentCourseEvaluation::canAccess()),
                ]),
            ]),
            Section::make()->schema([
                Checkbox::make('is_internship')->label('Internship / clerkship / cadetship subject')->live(),
                Grid::make(['default' => 1, 'md' => 12])->schema([
                    Select::make('subject_id')->label('Subject code')->required()->searchable()->live()->columnSpan(['md' => 3])
                        ->options(fn (Get $get) => $this->subjectOptions($get('grade_level_id')))
                        ->afterStateUpdated(fn ($state, Set $set) => $set('credit_earned', $this->subjectUnits($state))),
                    Text::make(fn (Get $get) => $this->curriculumSubject($get('subject_id'))?->subject->name ?? '-')->columnSpan(['md' => 4]),
                    Text::make(fn (Get $get) => ($units = $this->subjectUnits($get('subject_id'))) === null ? '-' : number_format($units, 1).' units')
                        ->columnSpan(['md' => 1]),
                    TextInput::make('credit_earned')->label('Credit earned')->numeric()->minValue(0)->maxValue(30)->columnSpan(['md' => 1]),
                    TextInput::make('final_grade')->label('Final grade')->numeric()->columnSpan(['md' => 1]),
                    Select::make('remark')->label('Remarks')->placeholder('From the grade')->columnSpan(['md' => 2])
                        ->options(CrossEnroleeGradeService::REMARKS),
                ]),
                Text::make('Enter if the subject code and title are different from the subject in the curriculum')->color('info'),
                Grid::make(['default' => 1, 'md' => 12])->schema([
                    TextInput::make('taken_code')->label('Subject code')->maxLength(30)->columnSpan(['md' => 3]),
                    TextInput::make('taken_title')->label('Subject title')->maxLength(255)->columnSpan(['md' => 6]),
                ]),
                Actions::make([
                    Action::make('add')->label('Add')->icon(Heroicon::OutlinedPlus)->action('add'),
                ]),
            ]),
        ]);
    }

    public function add(): void
    {
        abort_unless(static::canAccess(), 403);
        $student = $this->student();
        if (! $student) {
            return;
        }
        $data = $this->entryForm->getState();

        try {
            $line = app(CrossEnroleeGradeService::class)->save($student, $data);
        } catch (ValidationException $e) {
            Notification::make()->danger()->title('Subject not added')->body(collect($e->errors())->flatten()->first())->send();

            return;
        }

        Notification::make()->success()->title('Subject added')->body("{$line->subject->code}, {$line->enrollment->term->name}")->send();
        $this->entry = [...$this->entry, 'subject_id' => null, 'credit_earned' => null, 'final_grade' => null, 'remark' => null,
            'taken_code' => null, 'taken_title' => null, 'is_internship' => false];
        $this->resetTable();
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => EnrollmentSubject::query()->with(['subject', 'enrollment.term.schoolYear', 'enrollment.gradeLevel'])
                ->whereNotNull('taken_at')
                ->whereHas('enrollment', fn (Builder $q) => $q->where('is_old_record', true)->where('student_id', $this->studentId ?? 0)))
            ->heading('Cross-enrolled subjects of the student')
            ->paginated([15, 30, 50])->defaultPaginationPageOption(30)
            ->emptyStateHeading('No cross-enrolled subjects yet')
            ->columns([
                TextColumn::make('taken_at')->label('School')->wrap(),
                TextColumn::make('enrollment.term.name')->label('School year / term'),
                TextColumn::make('enrollment.gradeLevel.name')->label('Year level'),
                TextColumn::make('subject.code')->label('Subject code')
                    ->description(fn (EnrollmentSubject $r) => $r->taken_code ? "Taken as {$r->taken_code}" : null),
                TextColumn::make('subject.name')->label('Subject title')->wrap()
                    ->description(fn (EnrollmentSubject $r) => $r->taken_title),
                TextColumn::make('subject.units')->label('Unit')->alignEnd(),
                TextColumn::make('credit_earned')->label('Credit earned')->alignEnd()->placeholder('-'),
                TextColumn::make('final_grade')->label('Final grade')->placeholder('-'),
                TextColumn::make('remark')->badge(),
                TextColumn::make('is_internship')->label('Internship')->formatStateUsing(fn (bool $state) => $state ? 'Yes' : '')->placeholder(''),
            ])
            ->recordActions([
                Action::make('remove')->label('Remove')->icon(Heroicon::OutlinedTrash)->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription('Removes this cross-enrolled subject (kept in the audit log).')
                    ->action(function (EnrollmentSubject $record) {
                        abort_unless(static::canAccess(), 403);
                        app(OldStudentRecordService::class)->remove($record);
                        Notification::make()->success()->title('Cross-enrolled subject removed')->send();
                    }),
            ]);
    }

    public function student(): ?Student
    {
        return $this->studentId ? Student::query()->with('curriculum.program')->find($this->studentId) : null;
    }

    private function resetEntry(): void
    {
        $this->entryForm->fill(['year_from' => now()->year - 1, 'year_to' => now()->year, 'semester' => TermType::FirstSemester->value]);
    }

    /** @return array<int, string> year levels of the student's curriculum */
    private function levelOptions(): array
    {
        $curriculumId = $this->student()?->curriculum_id ?? 0;

        return GradeLevel::query()->whereIn('id', CurriculumSubject::query()->where('curriculum_id', $curriculumId)->select('grade_level_id'))
            ->orderBy('sort_order')->pluck('name', 'id')->all();
    }

    /** @return array<int, string> subjects of the student's curriculum (of the chosen year level first) */
    private function subjectOptions(mixed $levelId): array
    {
        return CurriculumSubject::query()->with('subject')->where('curriculum_id', $this->student()?->curriculum_id ?? 0)
            ->get()
            ->sortBy(fn (CurriculumSubject $r) => [(int) $r->grade_level_id !== (int) $levelId, $r->subject->code])
            ->mapWithKeys(fn (CurriculumSubject $r) => [$r->subject_id => $r->subject->code])
            ->all();
    }

    private function curriculumSubject(mixed $subjectId): ?CurriculumSubject
    {
        return filled($subjectId) ? CurriculumSubject::query()->with('subject')
            ->where('curriculum_id', $this->student()?->curriculum_id ?? 0)->where('subject_id', $subjectId)->first() : null;
    }

    private function subjectUnits(mixed $subjectId): ?float
    {
        $subject = $this->curriculumSubject($subjectId)?->subject;

        return $subject ? (float) $subject->units : null;
    }
}
