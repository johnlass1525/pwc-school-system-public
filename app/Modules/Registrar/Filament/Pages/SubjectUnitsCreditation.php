<?php

namespace App\Modules\Registrar\Filament\Pages;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Registrar\Models\CurriculumSubject;
use App\Modules\Registrar\Models\SubjectCreditation;
use App\Modules\Registrar\Services\ChecklistService;
use App\Modules\Registrar\Services\CrossEnroleeGradeService;
use App\Modules\Registrar\Services\SubjectCreditationService;
use App\Modules\Students\Models\Student;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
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
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Registrar > Subject Units Creditation: pick a student with a curriculum to list its subjects with the student's
 * status on each (from the checklist). Credit a subject (or several at once) from studies elsewhere: the school, the
 * subject code and title taken there, its grade and the units credited; Remove credit takes it back. Credited
 * subjects count as passed on the checklist. Listed in the sidebar by RegistrarMenu.
 */
class SubjectUnitsCreditation extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|UnitEnum|null $navigationGroup = 'Registrar';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'Subject Units Creditation';

    protected static ?string $slug = 'subject-units-creditation';

    protected string $view = 'registrar::subject-units-creditation';

    #[Url(as: 'student')]
    public ?int $studentId = null;

    /** @var array<string, mixed> */
    public ?array $data = [];

    /** @var array<string, array<string, mixed>>|null checklist rows by subject code */
    private ?array $checklistRows = null;

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class) && (bool) auth()->user()?->can('registrar.view');
    }

    public static function canCredit(): bool
    {
        return (bool) auth()->user()?->can('registrar.documents');
    }

    public function mount(): void
    {
        $this->form->fill(['student_id' => $this->studentId]);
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
                        $this->checklistRows = null;
                        $this->resetTable();
                    }),
            ]),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => CurriculumSubject::query()->with(['subject', 'gradeLevel'])
                ->where('curriculum_id', $this->student()?->curriculum_id ?? 0))
            ->modifyQueryUsing(fn (Builder $query) => $query->join('grade_levels', 'grade_levels.id', '=', 'curriculum_subjects.grade_level_id')
                ->select('curriculum_subjects.*')
                ->orderBy('grade_levels.sort_order')->orderByRaw("case curriculum_subjects.term_type when 'full_year' then 0 when 'first_semester' then 1 when 'second_semester' then 2 else 3 end")
                ->orderBy('curriculum_subjects.sort_order')->orderBy('curriculum_subjects.id'))
            ->heading('Curriculum subjects')
            ->description('Credit subjects taken at another school or in a previous course. A credited subject counts as passed on the checklist.')
            ->paginated([15, 30, 50, 100])->defaultPaginationPageOption(50)
            ->emptyStateHeading('Pick a student')
            ->columns([
                TextColumn::make('term')->label('Year / term')
                    ->state(fn (CurriculumSubject $record) => "{$record->gradeLevel->name}, {$record->term_type->getLabel()}"),
                TextColumn::make('subject.code')->label('Subject code')->searchable(),
                TextColumn::make('subject.name')->label('Subject title')->wrap()->searchable(),
                TextColumn::make('subject.units')->label('Units')->alignEnd(),
                TextColumn::make('status')->label('Status')->badge()
                    ->state(fn (CurriculumSubject $record) => $this->checklistRow($record)['status'] ?? ChecklistService::NOT_TAKEN)
                    ->color(fn (string $state) => ChecklistService::color($state)),
                TextColumn::make('grade')->label('Grade')->placeholder('-')
                    ->state(fn (CurriculumSubject $record) => $this->checklistRow($record)['grade'] ?? null),
                TextColumn::make('credit_earned')->label('Units credited')->alignEnd()->placeholder('-')
                    ->state(fn (CurriculumSubject $record) => $this->checklistRow($record)['credit_earned'] ?? null),
                TextColumn::make('source')->label('Taken / credited')->wrap()->placeholder('-')
                    ->state(fn (CurriculumSubject $record) => $this->checklistRow($record)['term'] ?? null),
            ])
            ->filters([
                SelectFilter::make('grade_level_id')->label('Year level')
                    ->options(fn () => CurriculumSubject::query()->where('curriculum_id', $this->student()?->curriculum_id ?? 0)
                        ->with('gradeLevel')->get()->pluck('gradeLevel.name', 'grade_level_id')->all()),
            ])
            ->recordActions([
                Action::make('credit')->label(fn (CurriculumSubject $record) => $this->credit($record) ? 'Edit credit' : 'Credit')
                    ->icon(Heroicon::OutlinedCheckBadge)
                    ->visible(fn (CurriculumSubject $record) => static::canCredit()
                        && ($this->credit($record) || ($this->checklistRow($record)['status'] ?? null) !== ChecklistService::PASSED))
                    ->modalHeading(fn (CurriculumSubject $record) => "Credit {$record->subject->code} {$record->subject->name}")
                    ->fillForm(fn (CurriculumSubject $record) => ($credit = $this->credit($record)) ? [
                        ...$credit->only(['taken_at', 'taken_code', 'taken_title', 'remarks']),
                        'grade' => $credit->grade, 'units_credited' => $credit->units_credited, 'credited_on' => $credit->credited_on->toDateString(),
                    ] : ['taken_at' => $this->student()?->last_school, 'units_credited' => $record->subject->units, 'credited_on' => now()->toDateString()])
                    ->schema(fn (CurriculumSubject $record) => $this->creditFields((float) $record->subject->units))
                    ->action(function (CurriculumSubject $record, array $data, Action $action) {
                        abort_unless(static::canCredit(), 403);
                        try {
                            app(SubjectCreditationService::class)->credit($this->student(), ['subject_id' => $record->subject_id, ...$data], auth()->user());
                        } catch (ValidationException $e) {
                            Notification::make()->danger()->title('Not credited')->body(collect($e->errors())->flatten()->first())->send();
                            $action->halt();
                        }
                        $this->checklistRows = null;
                        Notification::make()->success()->title("{$record->subject->code} credited")->send();
                    }),
                Action::make('removeCredit')->label('Remove credit')->icon(Heroicon::OutlinedXMark)->color('danger')
                    ->visible(fn (CurriculumSubject $record) => static::canCredit() && $this->credit($record) !== null)
                    ->requiresConfirmation()
                    ->modalDescription('The subject is no longer credited (kept in the audit log).')
                    ->action(function (CurriculumSubject $record) {
                        abort_unless(static::canCredit(), 403);
                        app(SubjectCreditationService::class)->remove($this->credit($record));
                        $this->checklistRows = null;
                        Notification::make()->success()->title('Credit removed')->send();
                    }),
            ])
            ->toolbarActions([
                BulkAction::make('creditSelected')->label('Credit selected')->icon(Heroicon::OutlinedCheckBadge)
                    ->visible(fn () => static::canCredit())
                    ->modalDescription('Each subject is credited with its full units. Subjects already passed are skipped.')
                    ->fillForm(fn () => ['taken_at' => $this->student()?->last_school, 'credited_on' => now()->toDateString()])
                    ->schema([
                        TextInput::make('taken_at')->label('School where taken')->maxLength(255),
                        DatePicker::make('credited_on')->label('Credited on')->required()->maxDate(now()),
                        TextInput::make('remarks')->maxLength(255),
                    ])
                    ->action(function (Collection $records, array $data) {
                        abort_unless(static::canCredit(), 403);
                        $credited = 0;
                        $skipped = [];
                        foreach ($records as $record) {
                            if ($this->credit($record) || ($this->checklistRow($record)['status'] ?? null) === ChecklistService::PASSED) {
                                $skipped[] = $record->subject->code;

                                continue;
                            }
                            app(SubjectCreditationService::class)->credit($this->student(), ['subject_id' => $record->subject_id, ...$data], auth()->user());
                            $credited++;
                        }
                        $this->checklistRows = null;
                        Notification::make()->success()->title("{$credited} subject(s) credited")
                            ->body($skipped === [] ? null : 'Skipped (already passed or credited): '.implode(', ', $skipped))->send();
                    })
                    ->deselectRecordsAfterCompletion(),
            ]);
    }

    public function student(): ?Student
    {
        return $this->studentId ? Student::query()->with('curriculum.program')->find($this->studentId) : null;
    }

    /** @return array<string, mixed>|null the student's checklist row of the subject */
    private function checklistRow(CurriculumSubject $record): ?array
    {
        if ($this->checklistRows === null) {
            $student = $this->student();
            $this->checklistRows = $student
                ? collect(app(ChecklistService::class)->build($student)['terms'])->flatMap(fn (array $term) => $term['rows'])->keyBy('code')->all()
                : [];
        }

        return $this->checklistRows[$record->subject->code] ?? null;
    }

    private function credit(CurriculumSubject $record): ?SubjectCreditation
    {
        return SubjectCreditation::query()->where('student_id', $this->studentId ?? 0)->where('subject_id', $record->subject_id)->first();
    }

    /** @return list<Component> */
    private function creditFields(float $units): array
    {
        return [
            TextInput::make('taken_at')->label('School where taken')->maxLength(255)
                ->datalist(fn () => app(CrossEnroleeGradeService::class)->schools()),
            Grid::make(2)->schema([
                TextInput::make('taken_code')->label('Subject code taken')->maxLength(30),
                TextInput::make('taken_title')->label('Subject title taken')->maxLength(255),
                TextInput::make('grade')->label('Grade')->numeric(),
                TextInput::make('units_credited')->label('Units credited')->required()->numeric()->minValue(0)->maxValue($units),
                DatePicker::make('credited_on')->label('Credited on')->required()->maxDate(now()),
                TextInput::make('remarks')->maxLength(255),
            ]),
        ];
    }
}
