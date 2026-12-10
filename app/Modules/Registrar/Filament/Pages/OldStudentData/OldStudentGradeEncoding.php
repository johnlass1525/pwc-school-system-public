<?php

namespace App\Modules\Registrar\Filament\Pages\OldStudentData;

use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\CurriculumSubject;
use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Registrar\Models\GradeLevel;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Services\OldStudentRecordService;
use App\Modules\Students\Models\Student;
use Filament\Actions\Action;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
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

/**
 * Old Student Data Mgmt > Grade Encoding (old system's three operations), final grades of a term taken before this
 * system (OldStudentRecordService):
 * - curriculum: an old student with a curriculum; the subjects of the chosen year level and semester are listed.
 * - other-course: subjects of another course (picked from Subject Maintenance).
 * - no-curriculum: the student's curriculum isn't in the system; subjects are typed in (added as inactive subjects).
 * Below: the student's old records, where a wrong grade can be removed.
 */
class OldStudentGradeEncoding extends OldStudentDataManagement implements HasTable
{
    use InteractsWithTable;

    /** @var array<string, string> mode => operation label */
    public const MODES = [
        'curriculum' => 'Grade Encoding (Old Student - With Curriculum)',
        'other-course' => 'Grade Encoding (Subjects From Other Course)',
        'no-curriculum' => 'Grade Encoding (Old Student - Curriculum Not Created)',
    ];

    protected static ?string $slug = 'old-student-data/grade-encoding';

    protected string $view = 'filament-panels::pages.page';

    #[Url]
    public string $mode = 'curriculum';

    /** @var array<string, mixed> */
    public ?array $data = [];

    public function mount(): void
    {
        abort_unless(array_key_exists($this->mode, self::MODES), 404);
        $this->form->fill();
    }

    public function getTitle(): string
    {
        return self::MODES[$this->mode];
    }

    public function getBreadcrumbs(): array
    {
        return [OldStudentDataManagement::getUrl() => 'Old Student Data Mgmt', 'Grade Encoding'];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('back')->label('Grade-Sheet Encoding Main Page')->icon(Heroicon::OutlinedArrowLeft)->color('gray')
                ->url(OldStudentDataManagement::getUrl()),
        ];
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make('Student and term')->schema([
                Grid::make(['default' => 1, 'md' => 2, 'xl' => 3])->schema([
                    $this->studentSelect(),
                    TextInput::make('school_year')->label('School year')->placeholder('2015-2016')->required()
                        ->regex('/^\d{4}\s*-\s*\d{4}$/')->validationMessages(['regex' => 'Write the school year as 2015-2016.']),
                    Select::make('semester')->options(TermType::class)->required()->live()
                        ->afterStateUpdated(fn (Get $get, Set $set) => $this->loadCurriculumRows($get, $set)),
                    Select::make('grade_level_id')->label('Year level')->required()->live()
                        ->options(fn (Get $get) => $this->levelOptions($get))
                        ->afterStateUpdated(fn (Get $get, Set $set) => $this->loadCurriculumRows($get, $set)),
                    Select::make('program_id')->label($this->mode === 'other-course' ? 'Other course' : 'Course / strand')
                        ->options(fn () => Program::query()->withTrashed()->orderBy('code')->get()->mapWithKeys(fn (Program $p) => [$p->id => "{$p->code} - {$p->name}"])->all())
                        ->searchable()
                        ->required($this->mode === 'other-course')
                        ->visible($this->mode !== 'curriculum'),
                ]),
            ]),
            Section::make('Final grades')
                ->description(fn (Get $get) => $this->gradeHint($get))
                ->schema([$this->rowsRepeater()]),
            Actions::make([
                Action::make('saveGrades')->label('Save grades')->icon(Heroicon::OutlinedCheck)->action('save'),
            ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedSchema::make('form'),
            Group::make([EmbeddedTable::make()])->visible(fn () => filled($this->data['student_id'] ?? null)),
        ]);
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);
        $data = $this->form->getState();
        $student = Student::query()->findOrFail($data['student_id']);

        try {
            $saved = app(OldStudentRecordService::class)->save($student, [
                'school_year' => $data['school_year'],
                'semester' => $data['semester'],
                'grade_level_id' => $data['grade_level_id'],
                'program_id' => $this->mode === 'curriculum' ? $student->program_id : ($data['program_id'] ?? null),
                'curriculum_id' => $this->mode === 'curriculum' ? $student->curriculum_id : null,
            ], array_values($data['rows'] ?? []));
        } catch (ValidationException $e) {
            Notification::make()->danger()->title('Grades not saved')->body(collect($e->errors())->flatten()->first())->send();

            return;
        }

        Notification::make()->success()->title("{$saved} grade(s) saved")->body("{$student->full_name}, {$data['school_year']}")->send();
        $this->data['rows'] = $this->mode === 'curriculum' ? $this->data['rows'] : [];
        $this->resetTable();
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => EnrollmentSubject::query()->with(['subject', 'enrollment.term.schoolYear', 'enrollment.gradeLevel', 'enrollment.program'])
                ->whereHas('enrollment', fn (Builder $q) => $q->where('is_old_record', true)->where('student_id', $this->data['student_id'] ?? 0)))
            ->heading('Old records of the student')
            ->paginated([15, 30, 50, 100])->defaultPaginationPageOption(30)
            ->emptyStateHeading('No old grades yet')
            ->columns([
                TextColumn::make('enrollment.term.name')->label('School year / semester'),
                TextColumn::make('enrollment.gradeLevel.name')->label('Year level'),
                TextColumn::make('enrollment.program.code')->label('Course / strand')->placeholder('-'),
                TextColumn::make('subject.code')->label('Subject code'),
                TextColumn::make('subject.name')->label('Subject title')->wrap(),
                TextColumn::make('subject.units')->label('Units')->alignEnd(),
                TextColumn::make('final_grade')->label('Final grade')->placeholder('-'),
                TextColumn::make('remark')->badge(),
            ])
            ->recordActions([
                Action::make('remove')->label('Remove')->icon(Heroicon::OutlinedTrash)->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription('Removes this old grade (kept in the audit log).')
                    ->action(function (EnrollmentSubject $record) {
                        abort_unless(static::canAccess(), 403);
                        app(OldStudentRecordService::class)->remove($record);
                        Notification::make()->success()->title('Old grade removed')->send();
                    }),
            ]);
    }

    private function studentSelect(): Select
    {
        $withCurriculum = $this->mode === 'curriculum';

        return Select::make('student_id')->label('Student')->required()->searchable()->live()
            ->placeholder('Search by student ID or name')
            ->getSearchResultsUsing(fn (string $search) => Student::query()
                ->when($withCurriculum, fn (Builder $q) => $q->whereNotNull('curriculum_id'))
                ->where(fn (Builder $q) => $q->where('student_no', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")->orWhere('first_name', 'like', "%{$search}%"))
                ->orderBy('last_name')->limit(20)->get()
                ->mapWithKeys(fn (Student $s) => [$s->id => "{$s->student_no} - {$s->full_name}"]))
            ->getOptionLabelUsing(fn ($value) => ($s = Student::find($value)) ? "{$s->student_no} - {$s->full_name}" : null)
            ->helperText($withCurriculum ? 'Only students with a curriculum are listed.' : null)
            ->afterStateUpdated(function (Get $get, Set $set) {
                $set('grade_level_id', null);
                $set('rows', []);
                $this->resetTable();
            });
    }

    /** @return array<int, string> */
    private function levelOptions(Get $get): array
    {
        $curriculumId = $this->mode === 'curriculum' ? Student::query()->whereKey($get('student_id'))->value('curriculum_id') : null;

        return GradeLevel::query()
            ->when($this->mode === 'curriculum', fn (Builder $q) => $q->whereIn('id', CurriculumSubject::query()->where('curriculum_id', $curriculumId ?? 0)->select('grade_level_id')))
            ->orderBy('sort_order')->pluck('name', 'id')->all();
    }

    /** Curriculum mode: list the curriculum's subjects of the chosen year level and semester. */
    private function loadCurriculumRows(Get $get, Set $set): void
    {
        if ($this->mode !== 'curriculum') {
            return;
        }
        $student = Student::query()->find($get('student_id'));
        $rows = $student?->curriculum_id && $get('grade_level_id') && $get('semester')
            ? CurriculumSubject::query()->with('subject')
                ->where('curriculum_id', $student->curriculum_id)
                ->where('grade_level_id', $get('grade_level_id'))
                ->where('term_type', $get('semester') instanceof TermType ? $get('semester')->value : $get('semester'))
                ->orderBy('sort_order')->get()
                ->map(fn (CurriculumSubject $row) => [
                    'subject_id' => $row->subject_id,
                    'subject' => "{$row->subject->code} - {$row->subject->name}",
                    'units' => (float) $row->subject->units,
                    'grade' => null,
                    'remark' => null,
                ])->all()
            : [];
        $set('rows', $rows);
    }

    private function rowsRepeater(): Repeater
    {
        $grade = TextInput::make('grade')->label('Final grade')->numeric();
        $remark = Select::make('remark')->label('Or')->options(OldStudentRecordService::REMARKS)->placeholder('Grade');

        $repeater = Repeater::make('rows')->hiddenLabel()->defaultItems(0)->reorderable(false);

        return match ($this->mode) {
            'curriculum' => $repeater->addable(false)
                ->table([TableColumn::make('Subject'), TableColumn::make('Units'), TableColumn::make('Final grade'), TableColumn::make('Or')])
                ->schema([
                    Hidden::make('subject_id'),
                    TextInput::make('subject')->disabled()->dehydrated(false),
                    TextInput::make('units')->disabled()->dehydrated(false),
                    $grade,
                    $remark,
                ]),
            'other-course' => $repeater->addActionLabel('Add subject')
                ->table([TableColumn::make('Subject'), TableColumn::make('Final grade'), TableColumn::make('Or')])
                ->schema([
                    Select::make('subject_id')->required()->searchable()
                        ->getSearchResultsUsing(fn (string $search) => Subject::query()
                            ->where(fn (Builder $q) => $q->where('code', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%"))
                            ->orderBy('code')->limit(30)->get()->mapWithKeys(fn (Subject $s) => [$s->id => "{$s->code} - {$s->name}"]))
                        ->getOptionLabelUsing(fn ($value) => ($s = Subject::withTrashed()->find($value)) ? "{$s->code} - {$s->name}" : null),
                    $grade,
                    $remark,
                ]),
            default => $repeater->addActionLabel('Add subject')
                ->table([TableColumn::make('Subject code'), TableColumn::make('Subject title'), TableColumn::make('Units'), TableColumn::make('Final grade'), TableColumn::make('Or')])
                ->schema([
                    TextInput::make('code')->required()->maxLength(30),
                    TextInput::make('name')->required()->maxLength(255),
                    TextInput::make('units')->numeric()->minValue(0)->maxValue(30)->default(0),
                    $grade,
                    $remark,
                ]),
        };
    }

    private function gradeHint(Get $get): string
    {
        $level = GradeLevel::query()->find($get('grade_level_id'));
        $scale = $level?->department->usesPointScale()
            ? 'College grades: 1.00 to 3.00 passing, 5.00 failed.'
            : 'Grades in percent: '.config('grading.percentage_min').' to 100.';

        return "{$scale} Pick INC or Dropped instead of a grade when there is none. Leave a subject blank to skip it.";
    }
}
