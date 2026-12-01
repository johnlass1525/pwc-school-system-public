<?php

namespace App\Modules\Registrar\Filament\Pages;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\HR\Models\Employee;
use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Models\Term;
use App\Modules\Registrar\Services\FacultyLoadService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * Faculty page: list of subjects a faculty member can teach (and their maximum load), and the
 * classes they handle in a semester. Classes are given to the faculty member here or on Class programs.
 */
class FacultySubjects extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|UnitEnum|null $navigationGroup = 'Registrar';

    protected static ?int $navigationSort = 26;

    protected static ?string $navigationLabel = 'Subjects faculty can teach';

    protected static ?string $title = 'Subjects faculty can teach';

    protected static ?string $slug = 'faculty-subjects';

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class) && (bool) auth()->user()?->can('registrar.view');
    }

    public static function canEdit(): bool
    {
        return (bool) auth()->user()?->can('registrar.setup');
    }

    public function getSubheading(): ?string
    {
        return 'The semester is optional: it shows the classes the faculty member handles. The list of subjects they can teach does not depend on it.';
    }

    public function mount(): void
    {
        $this->form->fill([
            'employee_id' => request()->integer('employee') ?: null,
            'term_id' => Term::query()->where('enrollment_open', true)
                ->whereIn('type', ['first_semester', 'second_semester', 'summer'])
                ->whereHas('schoolYear', fn ($q) => $q->where('is_current', true))->value('id'),
        ]);
    }

    public function employee(): ?Employee
    {
        $id = $this->data['employee_id'] ?? null;

        return $id ? Employee::query()->with(['department', 'position'])->find($id) : null;
    }

    public function term(): ?Term
    {
        $id = $this->data['term_id'] ?? null;

        return $id ? Term::query()->find($id) : null;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->columns(['default' => 1, 'md' => 2])->components([
            Select::make('employee_id')
                ->label('Employee')
                ->placeholder('Search by employee ID or name')
                ->searchable()
                ->live()
                ->getSearchResultsUsing(fn (string $search) => Employee::query()->active()
                    ->where(fn ($query) => $query->where('employee_no', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhere('first_name', 'like', "%{$search}%"))
                    ->orderBy('last_name')->limit(20)->get()
                    ->mapWithKeys(fn (Employee $e) => [$e->id => "{$e->employee_no} - {$e->full_name}"]))
                ->getOptionLabelUsing(fn ($value) => ($e = Employee::find($value)) ? "{$e->employee_no} - {$e->full_name}" : null)
                ->afterStateUpdated(fn () => $this->resetTable()),
            Select::make('term_id')
                ->label('School year / semester')
                ->placeholder('Optional')
                ->options(fn () => Term::query()->with('schoolYear')
                    ->whereIn('type', ['first_semester', 'second_semester', 'summer'])->get()
                    ->sortByDesc(fn (Term $t) => $t->schoolYear->name.$t->type->value)
                    ->mapWithKeys(fn (Term $t) => [$t->id => $t->name]))
                ->live()
                ->afterStateUpdated(fn () => $this->resetTable()),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Faculty')->schema([EmbeddedSchema::make('form')]),

            Text::make('Choose a faculty member to see the subjects they can teach and their load.')
                ->visible(fn () => $this->employee() === null),

            Section::make('Employee')
                ->visible(fn () => $this->employee() !== null)
                ->schema(fn () => $this->employeeEntries()),

            Section::make('List of subjects faculty can teach')
                ->visible(fn () => $this->employee() !== null)
                ->description(fn () => 'Maximum load units: '.($this->employee()?->max_load_units !== null ? number_format((float) $this->employee()->max_load_units, 1) : 'not set'))
                ->headerActions([$this->updateSubjectsAction(), $this->printAction()])
                ->schema(fn () => [
                    $this->employee() && app(FacultyLoadService::class)->canTeach($this->employee())->isNotEmpty()
                        ? RepeatableEntry::make('can_teach')
                            ->hiddenLabel()
                            ->state(fn () => app(FacultyLoadService::class)->canTeach($this->employee())
                                ->map(fn (Subject $s) => ['group' => $s->subject_group ?: '-', 'code' => $s->code, 'title' => $s->name])->all())
                            ->table([TableColumn::make('Subject group'), TableColumn::make('Subject code'), TableColumn::make('Subject title')])
                            ->schema([TextEntry::make('group'), TextEntry::make('code')->weight('medium'), TextEntry::make('title')])
                        : Text::make('No subjects yet. Use "Update list" to add the subjects this faculty member can teach. Until then, they can be given any subject.'),
                ]),

            EmbeddedTable::make()->visible(fn () => $this->employee() !== null && $this->term() !== null),
        ]);
    }

    /** @return array<int, mixed> */
    private function employeeEntries(): array
    {
        $e = $this->employee();
        if (! $e) {
            return [];
        }
        $entry = fn (string $name, string $label, mixed $state) => TextEntry::make($name)->label($label)->state($state)->placeholder('-');

        return [
            Grid::make(['default' => 1, 'sm' => 2, 'lg' => 4])->schema([
                $entry('e_no', 'Employee ID', $e->employee_no)->weight('bold'),
                $entry('e_name', 'Employee name', $e->full_name),
                $entry('e_dept', 'College / department', $e->department?->name),
                $entry('e_type', 'Employment type', $e->position?->title),
                $entry('e_status', 'Employment status', $e->employment_status)->badge(),
            ]),
        ];
    }

    public function updateSubjectsAction(): Action
    {
        return Action::make('updateSubjects')
            ->label('Update list')
            ->icon(Heroicon::OutlinedArrowPath)
            ->visible(fn () => self::canEdit())
            ->modalHeading('Update list of subjects faculty can teach and maximum load units')
            ->modalWidth('3xl')
            ->fillForm(fn () => [
                'subject_ids' => $this->employee()?->teachableSubjects()->pluck('subjects.id')->all() ?? [],
                'max_load_units' => $this->employee()?->max_load_units,
            ])
            ->schema([
                Select::make('subject_ids')
                    ->label('Subjects')
                    ->multiple()
                    ->searchable()
                    ->options(fn () => Subject::query()->where('is_active', true)->orderBy('code')->get()
                        ->mapWithKeys(fn (Subject $s) => [$s->id => "{$s->code} - {$s->name}"]))
                    ->helperText('Type a code or title to find a subject.'),
                TextInput::make('max_load_units')
                    ->label('Maximum load units')
                    ->numeric()
                    ->step(0.5)
                    ->minValue(0.5)
                    ->maxValue(99)
                    ->helperText('Leave empty for no limit.'),
            ])
            ->action(function (array $data, Action $action) {
                try {
                    app(FacultyLoadService::class)->setSubjects($this->employee(), $data['subject_ids'] ?? [], $data['max_load_units'] ?? null);
                } catch (ValidationException $e) {
                    Notification::make()->danger()->title('Not saved')->body(collect($e->errors())->flatten()->first())->send();
                    $action->halt();
                }
                Notification::make()->success()->title('List of subjects updated')->send();
                $this->resetTable();
            });
    }

    public function printAction(): Action
    {
        return Action::make('print')
            ->label('Print')
            ->icon(Heroicon::OutlinedPrinter)
            ->color('gray')
            ->url(fn () => $this->employee() ? route('documents.faculty-load', array_filter([
                'employee' => $this->employee()->id,
                'term' => $this->term()?->id,
            ])) : null, shouldOpenInNewTab: true);
    }

    public function table(Table $table): Table
    {
        $service = app(FacultyLoadService::class);

        return $table
            ->heading(fn () => 'List of subjects currently handled'.($this->term() ? ' · '.$this->term()->name : ''))
            ->description(function () use ($service) {
                $e = $this->employee();
                $t = $this->term();
                if (! $e || ! $t) {
                    return null;
                }
                $load = $service->load($e, $t);

                return sprintf('Current load: %.1f units', $load)
                    .($e->max_load_units !== null ? sprintf(' of %.1f maximum', $e->max_load_units).($load > (float) $e->max_load_units ? ' (over the maximum)' : '') : '');
            })
            ->query(fn () => ClassSchedule::query()
                ->with(['subject', 'section', 'room'])
                ->where('instructor_id', $this->data['employee_id'] ?? 0)
                ->where('term_id', $this->data['term_id'] ?? 0))
            ->defaultSort('time_from')
            ->paginated(false)
            ->columns([
                TextColumn::make('subject.code')->label('Subject code')->weight('medium'),
                TextColumn::make('subject.name')->label('Subject title')->wrap(),
                TextColumn::make('units')->label('Lec/Lab units')
                    ->state(fn (ClassSchedule $r) => sprintf('%.1f/%.1f', $r->subject->lec_units, $r->subject->lab_units)),
                TextColumn::make('component')->label('Part')->badge(),
                TextColumn::make('section.name')->label('Section'),
                TextColumn::make('subject_term')->label('Term')->badge()->color('warning')->placeholder('-'),
                TextColumn::make('schedule_text')->label('Schedule'),
                TextColumn::make('room.code')->label('Room #')->placeholder('TBA'),
            ])
            ->headerActions([
                Action::make('assign')
                    ->label('Assign class')
                    ->icon(Heroicon::OutlinedPlus)
                    ->visible(fn () => self::canEdit())
                    ->modalDescription('Classes of this semester without an instructor, for the subjects this faculty member can teach.')
                    ->schema([
                        Select::make('schedule_id')
                            ->label('Class')
                            ->required()
                            ->searchable()
                            ->options(fn () => $this->employee() && $this->term()
                                ? $service->openClasses($this->employee(), $this->term())->mapWithKeys(fn (ClassSchedule $s) => [
                                    $s->id => "{$s->subject->code} · {$s->section->name} · {$s->component->getLabel()} · {$s->schedule_text}".($s->room ? " · {$s->room->code}" : ''),
                                ])
                                : [])
                            ->helperText('Classes are created on Class programs.'),
                    ])
                    ->action(function (array $data, Action $action) use ($service) {
                        try {
                            $service->assign($this->employee(), ClassSchedule::query()->findOrFail($data['schedule_id']));
                        } catch (ValidationException $e) {
                            Notification::make()->danger()->title('Not assigned')->body(collect($e->errors())->flatten()->first())->send();
                            $action->halt();
                        }
                        Notification::make()->success()->title('Class assigned')->send();
                    }),
            ])
            ->recordActions([
                Action::make('remove')
                    ->label('Remove')
                    ->color('danger')
                    ->icon(Heroicon::OutlinedXMark)
                    ->visible(fn () => self::canEdit())
                    ->requiresConfirmation()
                    ->modalDescription('The class stays on the class program without an instructor.')
                    ->action(fn (ClassSchedule $record) => $service->unassign($record)),
            ])
            ->emptyStateHeading('No classes handled this semester');
    }
}
