<?php

namespace App\Modules\HR\Filament\Pages;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\HR\Models\EdtrSetting;
use App\Modules\HR\Models\EdtrZone;
use App\Modules\HR\Models\Employee;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Navigation\NavigationItem;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;

use function Filament\Support\original_request;

class EdtrZoning extends Page implements HasTable
{
    use InteractsWithTable;

    public const GROUP = 'DTR Zoning';

    public const SCREENS = [
        'attendance-zones' => 'Attendance Zones',
        'kiosk-zone' => 'Set Local Kiosk Zone',
        'employee-zones' => 'Assign Employee Zones',
        'zone-punch-history' => 'Zone Punch History',
    ];

    public const ABILITIES = ['hr.view', 'hr.manage', 'hr.attendance'];

    protected static ?string $slug = 'edtr/zoning';

    #[Locked]
    public string $screen = 'attendance-zones';

    public array $data = [];

    public static function permissionKey(string $screen): string
    {
        return 'hr.edtr.zoning.'.$screen;
    }

    public static function canAccess(): bool
    {
        return collect(array_keys(self::SCREENS))->contains(self::canAccessScreen(...));
    }

    public static function canAccessScreen(string $screen): bool
    {
        return PageAccess::allowsPage(self::permissionKey($screen)) && (bool) auth()->user()?->can(self::ABILITIES);
    }

    public static function getNavigationItems(): array
    {
        $children = [];
        foreach (self::SCREENS as $screen => $label) {
            if (! self::canAccessScreen($screen)) {
                continue;
            }

            if ($screen === 'zone-punch-history') {
                $children[] = NavigationItem::make($label)->url(EdtrZonePunchHistory::getUrl())
                    ->isActiveWhen(fn (): bool => original_request()->routeIs(EdtrZonePunchHistory::getRouteName()));
            } else {
                $children[] = NavigationItem::make($label)->url(self::getUrl(['screen' => $screen]))
                    ->isActiveWhen(fn (): bool => original_request()->routeIs(self::getRouteName())
                        && original_request()->query('screen', 'attendance-zones') === $screen);
            }
        }

        return $children === [] ? [] : [
            NavigationItem::make(self::GROUP)->group('Edtr')->sort(10)->icon(Heroicon::OutlinedMapPin)
                ->extraAttributes(['data-edtr-section' => true])->childItems($children),
        ];
    }

    public function mount(): void
    {
        $screen = request()->query('screen', 'attendance-zones');
        abort_unless(is_string($screen) && isset(self::SCREENS[$screen]), 404);
        $this->screen = $screen;
        $this->hydrate();

        if ($screen === 'zone-punch-history') {
            $this->redirect(EdtrZonePunchHistory::getUrl());
        } elseif ($screen === 'kiosk-zone') {
            $this->form->fill(['edtr_zone_id' => EdtrZone::localKioskZoneId()]);
        }
    }

    public function hydrate(): void
    {
        abort_unless(self::canAccessScreen($this->screen), 403);
    }

    public function getTitle(): string
    {
        return self::SCREENS[$this->screen];
    }

    public function getSubheading(): ?string
    {
        return match ($this->screen) {
            'attendance-zones' => 'Define the locations used in kiosk attendance records.',
            'kiosk-zone' => 'Set the zone recorded by the biometric kiosk on this workstation.',
            'employee-zones' => 'Assign a zone to each employee. Punches at a different zone are flagged in Zone Punch History.',
            default => null,
        };
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components($this->screen === 'kiosk-zone'
            ? [Section::make()->schema([EmbeddedSchema::make('form')])]
            : [EmbeddedTable::make()]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            $this->zonePicker()->helperText('Leave blank to record kiosk punches without a zone.'),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return $this->screen === 'kiosk-zone' ? [
            Action::make('saveKioskZone')->label('Save kiosk zone')->action($this->saveKioskZone(...)),
        ] : [];
    }

    public function saveKioskZone(): void
    {
        abort_unless($this->screen === 'kiosk-zone' && self::canAccessScreen('kiosk-zone'), 403);
        EdtrSetting::query()->updateOrCreate(['section' => 'kiosk-zone'], ['values' => $this->form->getState()]);
        Notification::make()->success()->title('Kiosk zone saved')->send();
    }

    public function table(Table $table): Table
    {
        return match ($this->screen) {
            'attendance-zones' => $this->zonesTable($table),
            'employee-zones' => $this->employeesTable($table),
            default => $table->query(EdtrZone::query()->whereRaw('1 = 0')),
        };
    }

    private function zonesTable(Table $table): Table
    {
        $fields = [
            TextInput::make('name')->required()->trim()->maxLength(100)->unique(ignoreRecord: true),
            TextInput::make('location')->label('Campus / building')->trim()->maxLength(150),
            Toggle::make('is_active')->label('Active')->default(true),
        ];

        return $table->query(EdtrZone::query())->defaultSort('name')
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('location')->label('Campus / building')->searchable()->placeholder('—'),
                IconColumn::make('is_active')->label('Active')->boolean(),
            ])->headerActions([CreateAction::make()->label('Add zone')->schema($fields)])
            ->recordActions([EditAction::make()->schema($fields)]);
    }

    private function employeesTable(Table $table): Table
    {
        return $table->query(Employee::query()->active()->with(['edtrZone', 'department']))->defaultSort('last_name')
            ->columns([
                TextColumn::make('employee_no')->label('Employee ID')->searchable(),
                TextColumn::make('full_name')->label('Employee')->searchable(['first_name', 'last_name']),
                TextColumn::make('department.name')->label('Office / department')->placeholder('—'),
                TextColumn::make('edtrZone.name')->label('Assigned zone')->placeholder('Unassigned'),
            ])->filters([SelectFilter::make('edtr_zone_id')->label('Assigned zone')->relationship('edtrZone', 'name')])
            ->recordActions([
                Action::make('assignZone')->label('Assign zone')
                    ->fillForm(fn (Employee $record): array => ['edtr_zone_id' => $record->edtr_zone_id])
                    ->schema([$this->zonePicker()->helperText('Leave blank to clear the assigned zone.')])
                    ->action(fn (Employee $record, array $data): bool => $record->update(['edtr_zone_id' => $data['edtr_zone_id'] ?? null])),
            ]);
    }

    private function zonePicker(): Select
    {
        return Select::make('edtr_zone_id')->label('Zone')->searchable()
            ->options(fn (): array => EdtrZone::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())
            ->rule(Rule::exists('edtr_zones', 'id')->where('is_active', true));
    }
}
