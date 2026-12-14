<?php

namespace App\Modules\Registrar\Filament\Pages;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Registrar\Filament\Pages\Concerns\PicksStudentEnrollment;
use App\Modules\Registrar\Filament\Resources\Curricula\CurriculumResource;
use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Registrar\Models\Section as SectionModel;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Models\SubjectChange;
use App\Modules\Registrar\Services\ChangeOfSubjectsService;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Registrar\Services\PrerequisiteService;
use App\Support\Filament\InSidebarSection;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ViewField;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Navigation\NavigationItem;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Form;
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
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * Change of subjects - add: add subjects to a student's enrollment from their own curriculum,
 * from another course's curriculum ("subjects from other course"), or any subject, in a chosen section.
 */
class AddSubjects extends Page implements HasTable
{
    use InSidebarSection {
        getNavigationItems as sectionNavigationItems;
    }
    use InteractsWithTable;
    use PicksStudentEnrollment;

    /** Opened as "Add Subject (Other Course)": the course / curriculum to add from is chosen, not the student's own. */
    public bool $otherCourse = false;

    /** Add, and Add Subject (Other Course): this page opened for another course's subjects. */
    public static function getNavigationItems(): array
    {
        $onPage = fn (): bool => \Filament\Support\original_request()->routeIs(static::getRouteName());
        $items = static::sectionNavigationItems();
        foreach ($items as $item) {
            if ($item->getLabel() === static::getNavigationLabel()) {
                $item->activeWhen(fn (): bool => $onPage() && ! \Filament\Support\original_request()->boolean('other'));
            }
        }

        return [
            ...$items,
            NavigationItem::make('Add Subject (Other Course)')
                ->group(static::getNavigationGroup())
                ->parentItem(static::getNavigationParentItem())
                ->sort(3)
                ->url(static::getUrl(['other' => 1]))
                ->activeWhen(fn (): bool => $onPage() && \Filament\Support\original_request()->boolean('other')),
        ];
    }

    public function getTitle(): string
    {
        return $this->otherCourse ? 'Change of subjects: add subject (other course)' : (string) static::$title;
    }

    protected static string|UnitEnum|null $navigationGroup = 'Enrollment';

    /** In the Change of Subjects dropdown of the Enrollment menu. */
    protected static ?string $navigationParentItem = 'Change of Subjects';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Add';

    protected static ?string $title = 'Change of subjects: add (also from other course)';

    protected static ?string $slug = 'add-subjects';

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class) && (bool) auth()->user()?->can('registrar.enroll');
    }

    public function mount(): void
    {
        $this->otherCourse = request()->boolean('other');
        $defaults = $this->pickerDefaults();
        $this->form->fill([...$defaults, ...$this->courseDefaults($defaults['enrollment_id'] ?? null), 'show_all' => false]);
    }

    /** @return array{program_id: ?int, curriculum_id: ?int} the student's own course and curriculum (none for other course) */
    private function courseDefaults(?int $enrollmentId): array
    {
        if ($this->otherCourse) {
            return ['program_id' => null, 'curriculum_id' => null];
        }

        $e = $enrollmentId ? Enrollment::query()->find($enrollmentId) : null;

        return ['program_id' => $e?->program_id, 'curriculum_id' => $e?->curriculum_id];
    }

    protected function afterPick(): void
    {
        $this->forget();
        foreach ($this->courseDefaults($this->data['enrollment_id'] ?? null) as $key => $value) {
            $this->data[$key] = $value;
        }
        $this->data['subject_id'] = null;
        $this->data['section_id'] = null;
        $this->resetTable();
    }

    private function subject(Get $get): ?Subject
    {
        $id = $get('subject_id');

        return $this->remember("subject:{$id}", fn () => $id ? Subject::query()->find($id) : null);
    }

    private function unmet(Get $get): string
    {
        return $this->remember('unmet:'.$get('subject_id'), function () use ($get) {
            $e = $this->enrollment();
            $s = $this->subject($get);

            return $e && $s ? implode(', ', app(PrerequisiteService::class)->missingForEnrollment($e, $s)) : '';
        });
    }

    private function overload(Get $get): ?string
    {
        return $this->remember('overload:'.$get('subject_id'), function () use ($get) {
            $e = $this->enrollment();
            $s = $this->subject($get);
            if (! $e || ! $s) {
                return null;
            }
            $service = app(ChangeOfSubjectsService::class);
            $max = $service->maxUnits($e);
            $after = $service->load($e) + (float) $s->units;

            return $max !== null && $after > $max ? sprintf('%.1f units, over the maximum of %.1f', $after, $max) : null;
        });
    }

    /** @return array<int, string> */
    private function clashes(Get $get): array
    {
        return $this->remember('clash:'.$get('subject_id').':'.$get('section_id'), fn () => ($e = $this->enrollment()) && ($s = $this->subject($get))
            ? app(ChangeOfSubjectsService::class)->conflicts($e, $s, $get('section_id') ? (int) $get('section_id') : null) : []);
    }

    public function form(Schema $schema): Schema
    {
        $service = app(ChangeOfSubjectsService::class);

        return $schema->statePath('data')->columns(['default' => 1, 'md' => 2])->components([
            ...$this->pickerComponents(),

            Section::make('Student')
                ->columnSpanFull()
                ->visible(fn () => $this->enrollment() !== null)
                ->schema(fn () => $this->studentEntries()),
            Section::make('List of subjects advised already for this semester')
                ->columnSpanFull()
                ->visible(fn () => $this->enrollment() !== null)
                ->schema(fn () => [$this->advisedList()]),

            Section::make('Subject to take')
                ->columnSpanFull()
                ->columns(['default' => 1, 'md' => 2])
                ->visible(fn () => $this->enrollment() !== null)
                ->schema([
                    Toggle::make('show_all')
                        ->label('Show all subjects')
                        ->helperText('Every subject of the department, not only a course\'s curriculum.')
                        ->live()
                        ->afterStateUpdated(function (Set $set) {
                            $set('subject_id', null);
                            $set('section_id', null);
                        })
                        ->columnSpanFull(),
                    Select::make('program_id')
                        ->label('Course program (optional to select)')
                        ->placeholder('Select a program')
                        ->options(fn () => CurriculumResource::programOptions())
                        ->hidden(fn (Get $get) => (bool) $get('show_all'))
                        ->live()
                        ->afterStateUpdated(function (Set $set, $state) {
                            $set('curriculum_id', $state ? Curriculum::query()->where('program_id', $state)->orderByDesc('effective_school_year')->value('id') : null);
                            $set('subject_id', null);
                            $set('section_id', null);
                        }),
                    Select::make('curriculum_id')
                        ->label('Course / major (curriculum)')
                        ->options(fn (Get $get) => $get('program_id')
                            ? Curriculum::query()->where('program_id', $get('program_id'))->orderByDesc('effective_school_year')->get()
                                ->mapWithKeys(fn (Curriculum $c) => [$c->id => $c->label])
                            : [])
                        ->hidden(fn (Get $get) => (bool) $get('show_all'))
                        ->live()
                        ->afterStateUpdated(function (Set $set) {
                            $set('subject_id', null);
                            $set('section_id', null);
                        }),
                    // Click a subject in the list to choose its section (and schedule) on a popup.
                    Hidden::make('section_id'),
                    ViewField::make('subject_id')
                        ->label('Subject to take')
                        ->view('registrar::add-subject-list')
                        ->viewData(fn (Get $get) => $this->subjectList($get))
                        ->required()
                        ->validationMessages(['required' => 'Click a subject in the list and choose its section.'])
                        ->columnSpanFull(),
                    Text::make(fn (Get $get) => ($clash = $this->clashes($get)) ? 'Schedule conflict with '.implode(', ', $clash).'.' : '')
                        ->color('danger')
                        ->columnSpanFull(),
                    TextInput::make('prerequisite_override')
                        ->label('Reason for overriding prerequisites')
                        ->helperText(fn (Get $get) => ($u = $this->unmet($get)) ? "Not yet passed: {$u}." : null)
                        ->visible(fn (Get $get) => $this->unmet($get) !== '')
                        ->required(fn (Get $get) => $this->unmet($get) !== '')
                        ->maxLength(255),
                    // Over the maximum: the overload must be approved first on Override student load.
                    Text::make(fn (Get $get) => ($o = $this->overload($get)) ? "The load would be {$o}. Approve an overload on Override student load first." : '')
                        ->color('danger')
                        ->columnSpanFull(),
                    Actions::make([
                        Action::make('toOverride')->label('Open Override student load')->icon(Heroicon::OutlinedScale)->link()
                            ->url(fn () => OverrideStudentLoad::getUrl(['enrollment' => $this->data['enrollment_id'] ?? null])),
                    ])->visible(fn (Get $get) => $this->overload($get) !== null && OverrideStudentLoad::canAccess())->columnSpanFull(),
                    Textarea::make('reason')->label('Reason for adding')->required()->minLength(5)->maxLength(255)->rows(2)
                        ->placeholder('e.g. back subject; petition approved; taken with BSA section'),
                    DatePicker::make('approved_on')->label('Date approved')->default(today())->maxDate(today()),
                ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Actions::make([
                Action::make('goToDrop')->label('Go to drop / withdraw')->icon(Heroicon::OutlinedMinusCircle)->link()
                    ->visible(fn () => DropSubjects::canAccess())
                    ->url(fn () => DropSubjects::getUrl(array_filter(['enrollment' => $this->data['enrollment_id'] ?? null]))),
            ])->alignEnd(),
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('add')
                ->footer([
                    Actions::make([
                        Action::make('add')->label('Add subject')->icon(Heroicon::OutlinedPlus)->submit('add')
                            ->visible(fn () => $this->enrollment() !== null),
                    ]),
                ]),
            EmbeddedTable::make()->visible(fn () => $this->enrollment() !== null),
        ]);
    }

    private function advisedList(): RepeatableEntry|Text
    {
        $e = $this->enrollment();
        $service = app(ChangeOfSubjectsService::class);
        $rows = $e ? $service->active($e)->map(function (EnrollmentSubject $l) use ($service, $e) {
            $meetings = $service->schedules($e, $l->subject_id, $l->effectiveSectionId());

            return [
                'code' => $l->subject->code,
                'title' => $l->subject->name,
                'lec' => number_format((float) $l->subject->lec_units, 1),
                'lab' => number_format((float) $l->subject->lab_units, 1),
                'units' => number_format((float) $l->subject->units, 1),
                'section' => ($l->section?->name ?? $e->section?->name ?? '-').($meetings->isNotEmpty() ? ' / '.$meetings->map(fn (ClassSchedule $s) => $s->room?->code ?? 'TBA')->unique()->implode(', ') : ''),
                'schedule' => $meetings->map(fn (ClassSchedule $s) => $s->schedule_text.($s->subject_term ? " ({$s->subject_term->getLabel()})" : ''))->implode('; ') ?: 'Not scheduled',
            ];
        })->all() : [];

        if ($rows === []) {
            return Text::make('No subjects on the load yet.');
        }

        return RepeatableEntry::make('advised')
            ->hiddenLabel()
            ->state($rows)
            ->table([
                TableColumn::make('Subject code'), TableColumn::make('Subject title'), TableColumn::make('Lec. units'),
                TableColumn::make('Lab. units'), TableColumn::make('Units taken'), TableColumn::make('Section / room'), TableColumn::make('Schedule'),
            ])
            ->schema([
                TextEntry::make('code')->weight('medium'), TextEntry::make('title'), TextEntry::make('lec'), TextEntry::make('lab'),
                TextEntry::make('units'), TextEntry::make('section'), TextEntry::make('schedule'),
            ]);
    }

    /**
     * Rows of the subject list: the subjects that can be added (curriculum or all) and the one chosen with its section.
     *
     * @return array{rows: array<int, array<string, mixed>>, chosen: ?int, section: ?string, schedule: ?string}
     */
    private function subjectList(Get $get): array
    {
        $e = $this->enrollment();
        $rows = $e ? $this->remember('rows:'.json_encode([$get('show_all'), $get('curriculum_id')]), fn () => app(ChangeOfSubjectsService::class)
            ->subjectRows($e, $get('curriculum_id') ? Curriculum::query()->find($get('curriculum_id')) : null, (bool) $get('show_all'))) : [];
        $section = $get('section_id') ? SectionModel::query()->find($get('section_id')) : null;
        $schedule = $e && $get('subject_id') ? app(ChangeOfSubjectsService::class)->schedules($e, (int) $get('subject_id'), $section?->id ?? $e->section_id)
            ->map(fn ($m) => trim($m->schedule_text.($m->room ? ' · '.$m->room->code : '')))->implode(' / ') : null;

        return [
            'rows' => $rows,
            'chosen' => $get('subject_id') ? (int) $get('subject_id') : null,
            'section' => $section?->name ?? ($get('subject_id') && $e?->section ? $e->section->name.' (own section)' : null),
            'schedule' => $schedule,
        ];
    }

    /**
     * Popup on clicking a subject: the sections that schedule it this semester, block or non-block, with days, time,
     * room, instructor and seats. Full sections and those clashing with the student's classes can't be picked.
     */
    public function chooseSectionAction(): Action
    {
        $choices = function (array $arguments) {
            $e = $this->enrollment();
            $subject = Subject::query()->find($arguments['subject'] ?? 0);
            if (! $e || ! $subject) {
                return collect();
            }
            $service = app(ChangeOfSubjectsService::class);

            return $this->remember('choices:'.$subject->id, fn () => $service->sectionChoices($e->term_id, $subject, null)
                ->map(fn (array $c) => ['section' => $c['section']] + ChangeOfSubjectsService::describeChoice($c, $service->conflicts($e, $subject, $c['section']->id))));
        };
        $needsSection = fn (array $arguments) => ($e = $this->enrollment()) && ($s = Subject::query()->find($arguments['subject'] ?? 0))
            && EnrollmentService::requiresSchedule($e->gradeLevel);

        return Action::make('chooseSection')
            ->modalHeading(fn (array $arguments) => ($s = Subject::query()->find($arguments['subject'] ?? 0)) ? "{$s->code} - {$s->name}" : 'Choose section')
            ->modalDescription('Choose the section the student takes this subject in.')
            ->modalWidth('2xl')
            ->modalSubmitActionLabel('Select')
            ->fillForm(fn (array $arguments) => ['section_id' => (int) ($this->data['subject_id'] ?? 0) === (int) ($arguments['subject'] ?? 0) ? ($this->data['section_id'] ?? null) : null])
            ->schema(fn (array $arguments) => [
                Radio::make('section_id')
                    ->label('Section and schedule')
                    ->options(fn () => $choices($arguments)->mapWithKeys(fn ($c) => [$c['section']->id => $c['label']])->all())
                    ->descriptions(fn () => $choices($arguments)->mapWithKeys(fn ($c) => [$c['section']->id => $c['description']])->all())
                    ->disableOptionWhen(fn (string $value) => (bool) ($choices($arguments)->first(fn ($c) => (string) $c['section']->id === $value)['blocked'] ?? false))
                    ->required(fn () => $needsSection($arguments))
                    ->visible(fn () => $choices($arguments)->isNotEmpty()),
                Text::make(fn () => $needsSection($arguments)
                    ? 'No section has a class schedule for this subject this semester, so it can\'t be added yet. Set it up on Class programs first.'
                    : 'No section has a class schedule for this subject this semester; it is taken in the student\'s own section.')
                    ->visible(fn () => $choices($arguments)->isEmpty()),
            ])
            ->action(function (array $data, array $arguments, Action $action) use ($needsSection) {
                if (empty($data['section_id']) && $needsSection($arguments)) {
                    Notification::make()->warning()->title('No section to choose')->body('This subject has no class schedule this semester yet.')->send();
                    $action->halt();
                }
                $this->forget();
                $this->data['subject_id'] = (int) $arguments['subject'];
                $this->data['section_id'] = $data['section_id'] ?? null;
            });
    }

    /** Clear the chosen subject. */
    public function clearChosenSubject(): void
    {
        $this->forget();
        $this->data['subject_id'] = null;
        $this->data['section_id'] = null;
    }

    public function add(ChangeOfSubjectsService $service): void
    {
        abort_unless(self::canAccess(), 403);
        $data = $this->form->getState();
        $enrollment = $this->enrollment();
        abort_unless($enrollment !== null, 404);

        try {
            $line = $service->add(
                $enrollment,
                Subject::query()->findOrFail($data['subject_id']),
                filled($data['section_id'] ?? null) ? SectionModel::query()->findOrFail($data['section_id']) : null,
                $data['reason'],
                $data['approved_on'] ?? null,
                $data['prerequisite_override'] ?? null,
            );
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(collect($e->errors())->mapWithKeys(fn ($m, $field) => ["data.{$field}" => $m])->all());
        }

        $this->forget();
        Notification::make()->success()->title("{$line->subject->code} added")->send();
        foreach (['subject_id', 'section_id', 'reason', 'prerequisite_override'] as $field) {
            $this->data[$field] = null;
        }
        $this->resetTable();
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Change of subjects history')
            ->query(fn () => SubjectChange::query()->with(['subject', 'section', 'changer'])->where('enrollment_id', $this->data['enrollment_id'] ?? 0)->latest('id'))
            ->paginated([10, 25])
            ->columns([
                TextColumn::make('created_at')->label('When')->dateTime('M j, Y g:i A'),
                TextColumn::make('action')->badge()->formatStateUsing(fn (string $state) => SubjectChange::ACTIONS[$state] ?? $state)
                    ->color(fn (string $state) => $state === 'add' || $state === 'restore' ? 'success' : 'danger'),
                TextColumn::make('subject.code')->label('Subject'),
                TextColumn::make('section.name')->label('Section')->placeholder('-'),
                TextColumn::make('remark')->formatStateUsing(fn (?string $state) => $state ? (ChangeOfSubjectsService::DROP_REMARKS[$state] ?? $state) : null)->placeholder('-'),
                TextColumn::make('reason')->wrap(),
                TextColumn::make('approved_on')->label('Approved')->date('M j, Y'),
                TextColumn::make('changer.name')->label('By')->placeholder('-'),
            ])
            ->emptyStateHeading('No changes yet');
    }
}
