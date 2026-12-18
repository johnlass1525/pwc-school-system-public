<?php

namespace App\Modules\HR\Filament\Pages;

use App\Modules\HR\Enums\SecurityMaintenanceType;
use App\Modules\HR\Filament\Resources\Employees\SecurityMaintenanceResource;
use App\Modules\HR\Models\SecurityDutyHoliday;
use App\Modules\HR\Models\SecurityDutySchedule;
use App\Modules\HR\Models\SecurityMaintenancePerson;
use App\Modules\HR\Models\SecurityOvertimeApproval;
use App\Modules\HR\Services\SecurityDutyService;
use App\Modules\HR\Services\SecurityMaintenancePunchService;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Navigation\NavigationItem;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;

use function Filament\Support\original_request;

class SecurityMaintenanceOperations extends Page implements HasTable
{
    use InteractsWithTable;

    private const SCREENS = [
        'adjustments' => 'Adjust Time In / Time Out',
        'schedules' => 'Duty Schedules',
        'holidays' => 'Duty Holidays',
        'overtime' => 'Approved Overtime',
    ];

    #[Locked]
    public string $screen = 'adjustments';

    public int|string|null $personnelId = null;

    public ?string $date = null;

    public static function canAccess(): bool
    {
        return SecurityMaintenanceDtr::canViewComputation();
    }

    public static function getNavigationItems(): array
    {
        $items = [];
        foreach (self::SCREENS as $screen => $title) {
            $items[] = NavigationItem::make($title)->group(SecurityMaintenanceResource::GROUP)->sort(60 + count($items))
                ->url(static::getUrl(['screen' => $screen]))
                ->isActiveWhen(fn (): bool => original_request()->routeIs(static::getRouteName())
                    && original_request()->query('screen', 'adjustments') === $screen);
        }

        return $items;
    }

    public function mount(): void
    {
        $screen = request()->query('screen', 'adjustments');
        abort_unless(is_string($screen) && isset(self::SCREENS[$screen]), 404);
        $this->screen = $screen;
        $this->date = today()->toDateString();
    }

    public function hydrate(): void
    {
        abort_unless(self::canAccess(), 403);
    }

    public function getTitle(): string
    {
        return self::SCREENS[$this->screen];
    }

    public function content(Schema $schema): Schema
    {
        if ($this->screen !== 'adjustments') {
            return $schema->components([EmbeddedTable::make()]);
        }

        return $schema->components([
            Section::make('Attendance punches')->columns(2)->schema([
                SecurityMaintenanceResource::personnelPicker('personnelId'),
                DatePicker::make('date')->label('Date')->required()->live(),
            ])->footerActions([$this->addPunchAction()]),
            View::make('hr::documents.security-punch-adjustments')
                ->viewData(fn (): array => ['punches' => $this->dailyPunches(), 'selected' => $this->personnelId !== null]),
        ]);
    }

    public function addPunchAction(): Action
    {
        return Action::make('addPunch')->label('Add punch')->visible(fn (): bool => $this->personnelId !== null)
            ->schema($this->punchFields())->fillForm(fn (): array => ['punched_at' => $this->date.' 08:00:00'])
            ->action(fn (array $data) => $this->savePunch($data));
    }

    public function editPunchAction(): Action
    {
        return Action::make('editPunch')->label('Edit punch')->schema($this->punchFields())
            ->fillForm(function (array $arguments): array {
                $punch = $this->dailyPunches()->firstWhere('key', $arguments['key'] ?? null);
                abort_unless($punch !== null, 404);

                return ['punched_at' => $punch['time']->toDateTimeString(), 'direction' => $punch['direction'], 'reason' => $punch['reason']];
            })
            ->action(fn (array $data, array $arguments) => $this->savePunch($data, $arguments['key']));
    }

    public function voidPunchAction(): Action
    {
        return Action::make('voidPunch')->label('Void punch')->color('danger')
            ->schema([Textarea::make('reason')->required()->maxLength(500)])
            ->action(fn (array $data, array $arguments) => $this->savePunch($data, $arguments['key'], void: true));
    }

    private function punchFields(): array
    {
        return [
            DateTimePicker::make('punched_at')->label('Date and time')->required(),
            Select::make('direction')->options(['in' => 'Time In', 'out' => 'Time Out'])->required()->in(['in', 'out']),
            Textarea::make('reason')->required()->maxLength(500),
        ];
    }

    private function dailyPunches(): Collection
    {
        if ($this->personnelId === null || blank($this->date)) {
            return collect();
        }
        $date = CarbonImmutable::parse($this->date);
        $person = SecurityMaintenancePerson::withTrashed()->findOrFail($this->personnelId);

        return app(SecurityMaintenancePunchService::class)->effectivePunches($person, $date->startOfDay(), $date->endOfDay());
    }

    private function savePunch(array $data, ?string $key = null, bool $void = false): void
    {
        abort_unless(self::canAccess() && $this->screen === 'adjustments', 403);
        if ($key !== null) {
            abort_unless($this->dailyPunches()->contains('key', $key), 404);
        }
        $person = SecurityMaintenancePerson::withTrashed()->findOrFail($this->personnelId);
        app(SecurityMaintenancePunchService::class)->adjust($person, auth()->user(), $data, $key, $void);
        Notification::make()->success()->title($void ? 'Punch voided' : 'Punch saved')->send();
    }

    public function table(Table $table): Table
    {
        return match ($this->screen) {
            'holidays' => $this->holidaysTable($table),
            'overtime' => $this->overtimeTable($table),
            default => $this->schedulesTable($table),
        };
    }

    private function schedulesTable(Table $table): Table
    {
        return $table->query(SecurityDutySchedule::query()->with('person'))
            ->defaultSort('effective_from', 'desc')
            ->columns([
                TextColumn::make('name')->searchable()->label('Schedule'),
                TextColumn::make('person.full_name')->label('Assigned to')->placeholder('Shared guard shift'),
                TextColumn::make('starts_at')->label('Time In'),
                TextColumn::make('ends_at')->label('Time Out'),
                TextColumn::make('effective_from')->date()->placeholder('—'),
                TextColumn::make('effective_through')->date()->placeholder('Open'),
                TextColumn::make('hourly_rate')->money('PHP')->placeholder('—'),
                TextColumn::make('is_active')->formatStateUsing(fn ($state): string => $state ? 'Active' : 'Inactive')->badge(),
            ])
            ->headerActions([
                Action::make('unscheduled')->label('Unscheduled personnel')
                    ->modalHeading('Active personnel without an individual schedule')
                    ->modalContent(fn () => view('hr::documents.security-unscheduled', [
                        'people' => SecurityMaintenancePerson::query()->active()
                            ->whereNotIn('id', SecurityDutySchedule::query()->whereNotNull('personnel_id')->where('is_active', true)
                                ->whereDate('effective_from', '<=', today())->where(fn (Builder $query) => $query
                                ->whereNull('effective_through')->orWhereDate('effective_through', '>=', today()))->select('personnel_id'))
                            ->orderBy('last_name')->orderBy('first_name')->get(),
                    ]))->modalSubmitAction(false),
                CreateAction::make('addShift')->label('Add shared guard shift')->model(SecurityDutySchedule::class)
                    ->schema($this->scheduleFields()),
                Action::make('assignSchedule')->label('Set individual schedule')
                    ->schema([
                        SecurityMaintenanceResource::personnelPicker('personnel_id')->required(),
                        DatePicker::make('effective_from')->label('Schedule start date')->required(),
                        ...$this->scheduleFields(),
                    ])->action(function (array $data): void {
                        abort_unless(self::canAccess(), 403);
                        $person = SecurityMaintenancePerson::withTrashed()->findOrFail($data['personnel_id']);
                        app(SecurityDutyService::class)->assignSchedule($person, $data);
                        Notification::make()->success()->title('Schedule saved')->send();
                    }),
            ])->recordActions([
                EditAction::make()->visible(fn (SecurityDutySchedule $record): bool => $record->personnel_id === null)
                    ->schema($this->scheduleFields()),
            ]);
    }

    private function scheduleFields(): array
    {
        return [
            TextInput::make('name')->label('Schedule name')->required()->maxLength(100),
            TimePicker::make('starts_at')->label('Time In (Mon–Sun)')->seconds(false)->required(),
            TimePicker::make('ends_at')->label('Time Out (Mon–Sun)')->seconds(false)->required()->different('starts_at'),
            TextInput::make('early_minutes')->label('Early time-in window (minutes)')->integer()->minValue(0)->maxValue(720)->default(0)->required(),
            Toggle::make('graveyard')->label('Graveyard shift'),
            Toggle::make('is_active')->label('Active')->default(true),
            ...array_map(fn (string $period): TextInput => TextInput::make($period.'_rate')->label(ucfirst($period).' rate')->numeric()->minValue(0)->maxValue(9999999999.99)->prefix('₱'),
                ['monthly', 'daily', 'hourly']),
        ];
    }

    private function holidaysTable(Table $table): Table
    {
        $fields = [
            TextInput::make('name')->label('Description')->required()->maxLength(200),
            DatePicker::make('starts_on')->label('Date from')->required(),
            DatePicker::make('ends_on')->label('Date to')->required()->afterOrEqual('starts_on'),
        ];

        return $table->query(SecurityDutyHoliday::query())->defaultSort('starts_on', 'desc')
            ->columns([TextColumn::make('name')->label('Description')->searchable(), TextColumn::make('starts_on')->date(), TextColumn::make('ends_on')->date()])
            ->headerActions([CreateAction::make()->label('Add holiday range')->model(SecurityDutyHoliday::class)->schema($fields)])
            ->recordActions([EditAction::make()->schema($fields), DeleteAction::make()]);
    }

    private function overtimeTable(Table $table): Table
    {
        return $table->query(SecurityOvertimeApproval::query()->with('person', 'approver'))->defaultSort('time_in', 'desc')
            ->columns([
                TextColumn::make('person.full_name')->label('Guard'),
                TextColumn::make('time_in')->dateTime(),
                TextColumn::make('time_out')->dateTime(),
                TextColumn::make('regular_minutes')->label('Regular hours')->formatStateUsing(fn (int $state): string => number_format($state / 60, 2)),
                TextColumn::make('overtime_minutes')->label('OT hours')->formatStateUsing(fn (int $state): string => number_format($state / 60, 2)),
                TextColumn::make('amount')->label('OT pay')->money('PHP'),
                TextColumn::make('status')->badge(),
                TextColumn::make('approver.name')->label('Approved by')->placeholder(fn (SecurityOvertimeApproval $record): string => $record->legacy_approver ?? '—'),
                TextColumn::make('approved_at')->dateTime(),
                TextColumn::make('remarks')->wrap(),
            ])->filters([
                Filter::make('period')->schema([DatePicker::make('from'), DatePicker::make('through')->afterOrEqual('from')])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $rows, string $date): Builder => $rows->whereDate('time_in', '>=', $date))
                        ->when($data['through'] ?? null, fn (Builder $rows, string $date): Builder => $rows->whereDate('time_in', '<=', $date))),
            ])->headerActions([
                Action::make('printApproved')->label('Print approved overtime')->schema([
                    SecurityMaintenanceResource::personnelPicker('personnel_id', fn (Builder $query): Builder => $query->where('designation', SecurityMaintenanceType::Guard))
                        ->label('Guard')->placeholder('All guards'),
                    DatePicker::make('from')->label('From')->default(today()->startOfMonth())->required(),
                    DatePicker::make('through')->label('To')->default(today())->required()->afterOrEqual('from'),
                ])->action(fn (array $data) => $this->redirect(route('documents.security-maintenance-approved-overtime', array_filter($data)))),
                Action::make('approve')->label('Approve overtime')->schema([
                    SecurityMaintenanceResource::personnelPicker('personnel_id', fn (Builder $query): Builder => $query->where('designation', SecurityMaintenanceType::Guard))
                        ->label('Guard')->required(),
                    DatePicker::make('date')->label('Shift date')->required()->live(),
                    Select::make('pair')->label('Completed shift')->options(fn (Get $get): array => $this->overtimeOptions($get('personnel_id'), $get('date')))->required(),
                    Textarea::make('remarks')->maxLength(500),
                ])->action(function (array $data): void {
                    abort_unless(self::canAccess(), 403);
                    $person = SecurityMaintenancePerson::withTrashed()->findOrFail($data['personnel_id']);
                    app(SecurityDutyService::class)->approve($person, CarbonImmutable::parse($data['date']), $data['pair'], auth()->user(), $data['remarks'] ?? null);
                    Notification::make()->success()->title('Overtime approved')->send();
                }),
            ])->recordActions([
                Action::make('revert')->label('Revert approval')->color('danger')->requiresConfirmation()
                    ->visible(fn (SecurityOvertimeApproval $record): bool => $record->status === 'approved')
                    ->action(function (SecurityOvertimeApproval $record): void {
                        abort_unless(self::canAccess(), 403);
                        app(SecurityDutyService::class)->revert($record);
                        Notification::make()->success()->title('Approval reverted')->send();
                    }),
            ]);
    }

    private function overtimeOptions(int|string|null $personnelId, ?string $date): array
    {
        if (blank($personnelId) || blank($date)) {
            return [];
        }
        $person = SecurityMaintenancePerson::withTrashed()->where('designation', SecurityMaintenanceType::Guard)->find($personnelId);
        if ($person === null) {
            return [];
        }

        $day = CarbonImmutable::parse($date);

        return collect(app(SecurityDutyService::class)->cutoff($person, $day->startOfDay(), $day->endOfDay()))
            ->filter(fn (array $row): bool => $row['pair'] !== null && $row['computed_ot'] > 0 && (float) $row['hourly_rate'] > 0 && ! $row['approved'])
            ->mapWithKeys(fn (array $row): array => [$row['pair'] => $row['in'].' – '.$row['out'].' · '.($row['computed_ot'] / 60).' OT hrs'])
            ->all();
    }
}
