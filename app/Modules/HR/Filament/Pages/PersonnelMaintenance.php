<?php

namespace App\Modules\HR\Filament\Pages;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\HR\Enums\EmploymentStatus;
use App\Modules\HR\Enums\HrReport;
use App\Modules\HR\Enums\PayBasis;
use App\Modules\HR\Enums\PersonnelScreen;
use App\Modules\HR\Filament\Resources\Employees\EmployeeResource;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\EmployeePersonnelRecord;
use App\Modules\HR\Models\Position;
use App\Modules\HR\Services\EmployeeService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class PersonnelMaintenance extends EmployeeHistoryPage implements HasTable
{
    use InteractsWithTable;

    #[Locked]
    public PersonnelScreen $screen = PersonnelScreen::Family;

    /** @var array<string, mixed> */
    public array $competencies = [];

    #[Locked]
    public ?int $competencyEmployeeId = null;

    #[Locked]
    public ?string $competencyVersion = null;

    public static function canAccessScreen(PersonnelScreen $screen): bool
    {
        $user = auth()->user();

        return $user?->can('hr.view') && $user->can('hr.manage') && PageAccess::allowsPage($screen->permissionKey());
    }

    public function mount(): void
    {
        $value = request()->query('screen');
        $screen = is_string($value) ? PersonnelScreen::tryFrom($value) : null;
        abort_unless($screen !== null && $screen !== PersonnelScreen::BatchPrint, 404);
        $this->screen = $screen;
        $this->hydrate();
        if ($this->screen->editsCompetencies()) {
            $this->employeeChanged();
        }
    }

    public function hydrate(): void
    {
        abort_unless(self::canAccessScreen($this->screen), 403);
    }

    public function getTitle(): string
    {
        return $this->screen->label();
    }

    protected function employeePicker(): Select
    {
        if ($this->screen !== PersonnelScreen::Rehire) {
            return parent::employeePicker();
        }

        return EmployeeResource::employeePicker('employeeId', modifyQueryUsing: fn (Builder $query): Builder => $query
            ->whereNotIn('employment_status', EmploymentStatus::active())->whereNotNull('date_separated'))
            ->label('Search separated employees');
    }

    protected function employeeChanged(): void
    {
        parent::employeeChanged();
        if ($this->screen->editsCompetencies()) {
            $employee = $this->employee;
            $items = $employee?->personnel_details[$this->screen->value] ?? [];
            $this->competencyEmployeeId = $employee?->id;
            $this->competencyVersion = $employee?->competencyRevisions()[$this->screen->value];
            $this->competenciesForm->fill(['items' => $items]);
        } elseif ($this->screen->storesRecords()) {
            $this->resetPage();
        }
    }

    protected function records(): array
    {
        return match ($this->screen) {
            PersonnelScreen::Skills, PersonnelScreen::Languages => [
                Form::make([Section::make()->schema([EmbeddedSchema::make('competenciesForm')])])
                    ->id('personnel-competencies-form')->livewireSubmitHandler('saveCompetencies')
                    ->footer([Actions::make([
                        Action::make('saveCompetencies')->label('Save '.$this->screen->value)
                            ->submit('saveCompetencies')->formId('personnel-competencies-form'),
                    ])]),
            ],
            PersonnelScreen::Rehire => [
                Section::make('Separation')->columns(2)->schema([
                    TextEntry::make('status')->state(fn () => $this->employee?->employment_status),
                    TextEntry::make('last_day')->state(fn () => $this->employee?->date_separated)->date()->placeholder('No separation recorded'),
                ]),
            ],
            default => [EmbeddedTable::make()],
        };
    }

    public function competenciesForm(Schema $schema): Schema
    {
        return $schema->statePath('competencies')->components([
            $this->screen === PersonnelScreen::Skills ? EmployeeResource::skillsInput('items') : EmployeeResource::languagesInput('items'),
        ]);
    }

    public function saveCompetencies(): void
    {
        $this->hydrate();
        abort_unless($this->screen->editsCompetencies(), 404);
        $employee = $this->editableEmployee();
        abort_unless($employee->id === $this->competencyEmployeeId, 409);
        $items = $this->competenciesForm->getState()['items'] ?? [];
        $key = $this->screen->value;

        DB::transaction(function () use ($employee, $items, $key): void {
            $current = Employee::withTrashed()->lockForUpdate()->findOrFail($employee->id);
            $details = $current->personnel_details ?? [];
            if ($this->competencyVersion !== $current->competencyRevisions()[$key]) {
                throw ValidationException::withMessages(['competencies.items' => 'These records changed. Select the employee again before saving.']);
            }

            $current->update(['personnel_details' => [...$details, $key => $items]]);
        });

        $this->employeeChanged();
        Notification::make()->success()->title($this->screen->label().' saved')->send();
    }

    protected function getHeaderActions(): array
    {
        if ($this->screen === PersonnelScreen::Relations && HrReports::canAccessReport(HrReport::EmployeeRelations)) {
            return [Action::make('openReport')->label('Employee Relations report')
                ->url(HrReports::getUrl(['report' => HrReport::EmployeeRelations->value]))];
        }

        if ($this->screen !== PersonnelScreen::Rehire) {
            return [];
        }

        return [
            Action::make('rehire')->label('Re-Hire Employee')
                ->visible(fn (): bool => $this->employee !== null && ! $this->employee->trashed()
                    && ! $this->employee->employment_status->isActive() && $this->employee->date_separated !== null)
                ->schema([
                    Select::make('position_id')->label('Position')->searchable()->required()->exists(Position::class, 'id')
                        ->options(fn () => Position::query()->orderBy('title')->pluck('title', 'id'))
                        ->default(fn () => $this->employee?->position_id),
                    Select::make('employment_status')->label('Employment tenure')->required()
                        ->options(collect(EmploymentStatus::active())->mapWithKeys(fn (EmploymentStatus $status): array => [$status->value => $status->getLabel()])),
                    DatePicker::make('starts_on')->label('Effective date')->required()->maxDate(today())->default(today()),
                    DatePicker::make('ends_on')->label('Contract end date')->afterOrEqual('starts_on')->minDate(today()),
                    Select::make('pay_basis')->options(PayBasis::class)->required()->default(PayBasis::Monthly->value),
                    TextInput::make('rate')->label('Pay rate')->prefix('PHP')->numeric()->minValue(0)->rule('decimal:0,2')->required(),
                    Textarea::make('notes')->label('Rehire notes')->maxLength(255)->columnSpanFull(),
                ])->action(function (array $data, Action $action): void {
                    $this->hydrate();
                    try {
                        app(EmployeeService::class)->rehire($this->editableEmployee(), $data);
                    } catch (ValidationException $exception) {
                        Notification::make()->danger()->title('Employee could not be rehired')
                            ->body(collect($exception->errors())->flatten()->first())->send();
                        $action->halt();
                    }
                    unset($this->employee);
                    Notification::make()->success()->title('Employee rehired')->send();
                }),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => EmployeePersonnelRecord::query()->withoutGlobalScope(SoftDeletingScope::class)
                ->where('employee_id', $this->employee?->id)->where('kind', $this->screen->value))
            ->recordTitleAttribute('title')
            ->defaultSort('recorded_on', 'desc')
            ->columns([
                TextColumn::make('title')->label($this->titleLabel())->wrap(),
                TextColumn::make('recorded_on')->label($this->dateLabel())->date()->sortable()->placeholder('-'),
            ])
            ->filters([TrashedFilter::make()])
            ->headerActions([
                CreateAction::make()->label('Add record')->schema(fn (): array => $this->recordFields())
                    ->using(function (array $data): EmployeePersonnelRecord {
                        $this->hydrate();
                        abort_unless($this->screen->storesRecords(), 404);

                        return $this->editableEmployee()->personnelRecords()->create([...$data, 'kind' => $this->screen]);
                    }),
            ])
            ->recordActions([
                ViewAction::make()->schema(fn (): array => $this->recordFields())
                    ->fillForm(fn (EmployeePersonnelRecord $record): array => $record->only(['title', 'recorded_on', 'details'])),
                EditAction::make()->schema(fn (): array => $this->recordFields())
                    ->fillForm(fn (EmployeePersonnelRecord $record): array => $record->only(['title', 'recorded_on', 'details'])),
                DeleteAction::make(),
                RestoreAction::make(),
            ]);
    }

    private function editableEmployee(): Employee
    {
        $employee = $this->employee;
        abort_if($employee === null, 404);
        Gate::authorize('update', $employee);

        return $employee;
    }

    private function titleLabel(): string
    {
        return match ($this->screen) {
            PersonnelScreen::Family => 'Full name',
            PersonnelScreen::Licenses => 'License',
            PersonnelScreen::Exams => 'Exam',
            PersonnelScreen::Affiliations => 'Organization',
            PersonnelScreen::Offenses => 'Incident',
            PersonnelScreen::Relations => 'Case title',
            default => 'Title',
        };
    }

    private function dateLabel(): string
    {
        return match ($this->screen) {
            PersonnelScreen::Family => 'Birth date',
            PersonnelScreen::Licenses => 'Issue date',
            PersonnelScreen::Trainings => 'Start date',
            PersonnelScreen::Affiliations => 'Date joined',
            PersonnelScreen::Offenses => 'Incident date',
            PersonnelScreen::Relations => 'Date opened',
            default => 'Date',
        };
    }

    private function recordFields(): array
    {
        $text = fn (string $key, string $label): TextInput => TextInput::make('details.'.$key)->label($label)->trim()->maxLength(255);
        $end = fn (string $label): DatePicker => DatePicker::make('details.ended_on')->label($label)->afterOrEqual('recorded_on');
        $hours = fn (): TextInput => TextInput::make('details.hours')->label('Hours')->numeric()->minValue(0);
        $date = DatePicker::make('recorded_on')->label($this->dateLabel());
        if ($this->screen === PersonnelScreen::Relations) {
            $date->required();
        }

        return [
            TextInput::make('title')->label($this->titleLabel())->trim()->required()->maxLength(255),
            $this->screen === PersonnelScreen::Family ? $date->maxDate(today()) : $date,
            ...match ($this->screen) {
                PersonnelScreen::Family => [
                    Select::make('details.relationship')->label('Relationship')->options(['Spouse' => 'Spouse', 'Child' => 'Child'])->required(),
                    $text('occupation_or_school', 'Occupation or school'),
                ],
                PersonnelScreen::Awards => [$text('category', 'Award type'), $text('grantor', 'Awarding organization')],
                PersonnelScreen::Scholarships => [
                    Select::make('details.category')->label('Type')->options(['Scholarship' => 'Scholarship', 'Research' => 'Research'])->required(),
                    $text('sponsor', 'Sponsor or institution'), $text('role', 'Role or status'),
                ],
                PersonnelScreen::Licenses => [$text('number', 'License number'), $text('issuer', 'Issuing authority'), $end('Expiration date')],
                PersonnelScreen::Exams => [$text('provider', 'Exam provider'), $text('result', 'Result'), $text('rating', 'Rating')],
                PersonnelScreen::Trainings => [$end('End date'), $text('organizer', 'Organizer'), $text('venue', 'Venue'), $hours()],
                PersonnelScreen::Affiliations => [$text('role', 'Membership role'), $end('Date ended')],
                PersonnelScreen::Activities => [$text('organization', 'Organization'), $text('role', 'Role'), $hours(), $end('End date')],
                PersonnelScreen::Offenses => [$text('status', 'Case status'), $text('action', 'Action taken'), $end('Resolution date')],
                PersonnelScreen::Relations => [
                    Select::make('details.category')->label('Case type')->required()->options([
                        'Grievance' => 'Grievance', 'Workplace concern' => 'Workplace concern', 'Mediation' => 'Mediation', 'Other' => 'Other',
                    ]),
                    Select::make('details.status')->label('Case status')->default('Open')->required()->options([
                        'Open' => 'Open', 'In progress' => 'In progress', 'Resolved' => 'Resolved', 'Closed' => 'Closed',
                    ]),
                    $end('Resolution date'),
                ],
                default => [],
            },
            Textarea::make('details.notes')->label('Notes')->maxLength(3000)->columnSpanFull(),
        ];
    }
}
