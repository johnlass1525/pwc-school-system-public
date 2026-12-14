<?php

namespace App\Modules\Students\Filament\Pages\Admission;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\GradeLevel;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\Term;
use App\Modules\Students\Enums\EntryStatus;
use App\Modules\Students\Enums\Regularity;
use App\Modules\Students\Enums\Sex;
use App\Modules\Students\Enums\StudentStatus;
use App\Modules\Students\Filament\Resources\Students\StudentResource;
use App\Modules\Students\Models\Student;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;

/**
 * Admission > Student's Info Mgmt > Create Old Student Basic Information (old system's "Old Student Manual
 * Registration Page"): a student who studied here before this system. First choose the operation, as on the old
 * system's main page: Basic Education (Preschool to Grade 12; Senior High picks a strand) or Higher Education
 * (College courses). Then enter the student ID from the old records and
 * Proceed (refused if the ID is already used); then the course, major, curriculum year, year level and term of entry
 * and the school year of that old record (not the current enrollment), entry status, gender and name. Save creates
 * the student (audited) and clears the form for the next one; Clear empties it.
 */
class CreateOldStudent extends AdmissionDropdownPage
{
    protected static ?string $navigationParentItem = "Student's Info Mgmt";

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Create Old Student Basic Information';

    protected static ?string $title = 'Old Student Manual Registration';

    protected static ?string $slug = 'admission/old-student';

    protected static string $permission = 'students.create';

    /** @var array<string, mixed> */
    public ?array $data = [];

    /** "basic" or "higher": chosen first (Operation); kept in the URL. */
    #[Url]
    public ?string $education = null;

    /** The student ID accepted by Proceed; the rest of the form opens once set. */
    public ?string $studentNo = null;

    public function mount(): void
    {
        if (! in_array($this->education, ['basic', 'higher'], true)) {
            $this->education = null;
        }
        $this->clearEntries();
    }

    public function chooseEducation(?string $education): void
    {
        $this->education = in_array($education, ['basic', 'higher'], true) ? $education : null;
        $this->clearEntries();
    }

    private function isBasic(): bool
    {
        return $this->education === 'basic';
    }

    /** Senior High: the year level chosen is Grade 11 / 12 (then a strand is picked, by semester). */
    private static function isSeniorHigh(mixed $gradeLevelId): bool
    {
        return $gradeLevelId && GradeLevel::query()->whereKey($gradeLevelId)->value('department') === Department::SeniorHigh->value;
    }

    /** @return Collection<int, Program> courses with that name (one per major) */
    private static function programsNamed(?string $name): Collection
    {
        return Program::query()->where('name', $name)->orderBy('major')->get();
    }

    private static function latestCurriculumId(?int $programId): ?int
    {
        return $programId ? Curriculum::query()->where('program_id', $programId)->orderByDesc('effective_school_year')->value('id') : null;
    }

    public function form(Schema $schema): Schema
    {
        $opened = fn () => $this->studentNo !== null;

        return $schema->statePath('data')->components([
            Section::make()->schema([
                Grid::make(['default' => 1, 'md' => 3])->schema([
                    TextInput::make('student_no')->label('Student ID')->required()->maxLength(20)
                        ->regex('/^[A-Za-z0-9-]{3,20}$/')
                        ->validationMessages(['regex' => 'Use 3-20 letters, numbers or dashes.'])
                        ->disabled($opened)
                        ->helperText(fn () => $this->studentNo ? 'Student ID is available.' : 'Enter the student ID from the old records, then Proceed.'),
                ]),
                Grid::make(['default' => 1, 'md' => 3])->visible($opened)->schema([
                    Select::make('course')->label(fn () => $this->isBasic() ? 'Strand' : 'Course')->required()->searchable()->live()->columnSpan(['md' => 2])
                        ->visible(fn (Get $get) => ! $this->isBasic() || self::isSeniorHigh($get('grade_level_id')))
                        ->options(fn () => Program::query()->where('department', $this->isBasic() ? Department::SeniorHigh : Department::College)
                            ->orderBy('name')->pluck('name', 'name')->all())
                        ->afterStateUpdated(function (?string $state, Set $set) {
                            $programs = self::programsNamed($state);
                            $programId = $programs->count() === 1 ? $programs->first()->id : null;
                            $set('program_id', $programId);
                            $set('curriculum_id', self::latestCurriculumId($programId));
                            if (! $this->isBasic()) {
                                $set('grade_level_id', null);
                            }
                        }),
                    Select::make('program_id')->label('Major')->required()->live()
                        ->visible(fn (Get $get) => filled($get('course')) && self::programsNamed($get('course'))->count() > 1)
                        ->options(fn (Get $get) => self::programsNamed($get('course'))
                            ->mapWithKeys(fn (Program $p) => [$p->id => $p->major ?: "{$p->code} (no major)"])->all())
                        ->afterStateUpdated(fn (?string $state, Set $set) => $set('curriculum_id', self::latestCurriculumId($state ? (int) $state : null))),
                    Select::make('curriculum_id')->label('Curr. Year')
                        ->visible(fn (Get $get) => ! $this->isBasic() || self::isSeniorHigh($get('grade_level_id')))
                        ->options(fn (Get $get) => Curriculum::query()->where('program_id', $get('program_id'))->orderByDesc('effective_school_year')->get()
                            ->mapWithKeys(fn (Curriculum $c) => [$c->id => $c->curriculum_year ?? $c->label])->all()),
                    Select::make('grade_level_id')->label('Year level entry')->required()->live()
                        // Basic: Preschool to Grade 12 (a Senior High level then asks for the strand); Higher: the course's levels.
                        ->options(fn (Get $get) => $this->isBasic()
                            ? GradeLevel::query()->where('department', '!=', Department::College)->orderBy('sort_order')->pluck('name', 'id')->all()
                            : (($p = Program::query()->find($get('program_id')))
                                ? GradeLevel::query()->where('department', $p->department)->orderBy('sort_order')->pluck('name', 'id')->all() : []))
                        ->afterStateUpdated(function (Set $set) {
                            if ($this->isBasic()) {
                                $set('course', null);
                                $set('program_id', null);
                                $set('curriculum_id', null);
                            }
                        }),
                    Select::make('term_type')->label('Term')->required()
                        ->visible(fn (Get $get) => ! $this->isBasic() || self::isSeniorHigh($get('grade_level_id')))
                        ->options(collect([TermType::FirstSemester, TermType::SecondSemester, TermType::Summer, TermType::FullYear])
                            ->mapWithKeys(fn (TermType $t) => [$t->value => $t->getLabel()])->all()),
                    Grid::make(2)->schema([
                        TextInput::make('year_from')->label('School Year')->required()->integer()->minValue(1950)->maxValue((int) now()->year)
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn ($state, Set $set) => $set('year_to', is_numeric($state) ? (int) $state + 1 : null)),
                        TextInput::make('year_to')->label('to')->required()->integer()->gt('year_from'),
                    ]),
                    Text::make('NOTE: Do not enter current enrolling information. Enter any of the student\'s old information.')->columnSpanFull(),
                ]),
            ]),
            Section::make()->visible($opened)->schema([
                Grid::make(['default' => 1, 'md' => 3])->schema([
                    Select::make('entry_status')->label('Student Entry status')->options(EntryStatus::class)->required(),
                    Select::make('sex')->label('Gender')->options(Sex::class)->required(),
                ]),
                Grid::make(['default' => 1, 'md' => 3])->schema([
                    TextInput::make('last_name')->label('Student last name')->required()->maxLength(100),
                    TextInput::make('first_name')->label('Student first name')->required()->maxLength(100),
                    TextInput::make('middle_name')->label('Student middle name')->maxLength(100),
                ]),
            ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        $chooser = fn (string $value, string $label) => Action::make('education_'.$value)->label($label)->link()
            ->action(fn () => $this->chooseEducation($value));

        return $schema->components([
            Section::make('Old student information management')
                ->visible(fn () => $this->education === null)
                ->schema([
                    Text::make('Operation:'),
                    Actions::make([$chooser('basic', 'Basic Education')]),
                    Actions::make([$chooser('higher', 'Higher Education')]),
                ]),
            Section::make(fn () => $this->isBasic() ? 'Basic Education' : 'Higher Education')
                ->visible(fn () => $this->education !== null)
                ->headerActions([
                    Action::make('back')->label('Go back')->icon(Heroicon::OutlinedArrowUturnLeft)->color('gray')->link()
                        ->action(fn () => $this->chooseEducation(null)),
                ])
                ->schema([EmbeddedSchema::make('form')]),
            Actions::make([
                Action::make('proceed')->label('Proceed')->icon(Heroicon::OutlinedArrowRight)
                    ->visible(fn () => $this->studentNo === null)->action(fn () => $this->proceed()),
                Action::make('save')->label('Save')->icon(Heroicon::OutlinedCheck)
                    ->visible(fn () => $this->studentNo !== null)->action(fn () => $this->save()),
                Action::make('clear')->label('Clear')->icon(Heroicon::OutlinedXMark)->color('gray')
                    ->action(fn () => $this->clearEntries()),
            ])->visible(fn () => $this->education !== null),
        ]);
    }

    /** Checks the student ID is not used yet, then opens the rest of the form. */
    public function proceed(): void
    {
        $this->form->validate();
        $studentNo = trim((string) $this->data['student_no']);
        $existing = Student::withTrashed()->where('student_no', $studentNo)->first();
        if ($existing) {
            throw ValidationException::withMessages(['data.student_no' => "Student ID {$studentNo} is already used by {$existing->full_name}."]);
        }
        $this->studentNo = $studentNo;
    }

    public function save(): void
    {
        abort_unless(self::canAccess(), 403);
        abort_unless($this->studentNo !== null, 422);
        $data = $this->form->getState();
        abort_unless($this->education !== null, 422);
        // Read the course from the page data: the Major field is hidden (left out of the state) when the course has one.
        $programId = filled($this->data['program_id'] ?? null) ? (int) $this->data['program_id'] : null;
        $data['term_type'] ??= TermType::FullYear->value; // Preschool to Grade 10 enroll for the full year
        if (Student::withTrashed()->where('student_no', $this->studentNo)->exists()) {
            throw ValidationException::withMessages(['data.student_no' => "Student ID {$this->studentNo} is already used."]);
        }

        $schoolYear = "{$data['year_from']}-{$data['year_to']}";
        $termType = TermType::from($data['term_type']);
        // The entry semester when that school year is in the system; otherwise it is kept in the entry remarks.
        $term = Term::query()->where('type', $termType)->whereHas('schoolYear', fn ($q) => $q->where('name', $schoolYear))->first();

        $student = new Student([
            'last_name' => $data['last_name'], 'first_name' => $data['first_name'], 'middle_name' => $data['middle_name'] ?? null,
            'sex' => $data['sex'], 'program_id' => $programId, 'curriculum_id' => $programId ? ($data['curriculum_id'] ?? null) : null,
            'grade_level_id' => $data['grade_level_id'], 'entry_status' => $data['entry_status'], 'regularity' => Regularity::Regular,
            'entry_term_id' => $term?->id, 'status' => StudentStatus::Active,
            'entry_remarks' => "Old student (manual registration). Entry: S.Y. {$schoolYear}, {$termType->getLabel()}.",
        ]);
        $student->student_no = $this->studentNo;
        $student->save(); // audited

        Notification::make()->success()->title("{$student->student_no} {$student->full_name} saved")
            ->actions([Action::make('open')->label('Open record')->url(StudentResource::getUrl('view', ['record' => $student]))])
            ->send();
        $this->clearEntries();
    }

    public function clearEntries(): void
    {
        $this->studentNo = null;
        $this->form->fill(['entry_status' => EntryStatus::CrossEnrollee->value, 'sex' => Sex::Male->value,
            'term_type' => $this->isBasic() ? null : TermType::FirstSemester->value]);
    }
}
