<?php

namespace App\Modules\HR\Filament\Pages;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\HR\Enums\SecurityMaintenanceType;
use App\Modules\HR\Filament\Resources\Employees\SecurityMaintenanceResource;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Livewire\Attributes\Locked;

use function Filament\Support\original_request;

class SecurityMaintenanceDtr extends Page
{
    protected static string|\UnitEnum|null $navigationGroup = SecurityMaintenanceResource::GROUP;

    protected static ?string $title = 'DTR Generator';

    public const REPORTS = [
        'dtr' => 'DTR Generator',
        'daily' => 'Daily Attendance',
        'range' => 'Attendance by Date Range',
        'computation' => 'Guard Cutoff Computation',
        'totals' => 'Guard Cutoff Totals',
    ];

    #[Locked]
    public string $report = 'dtr';

    public string $designation = 'guard';

    public int|string|null $personnelId = null;

    public ?string $month = null;

    public int|string $cutoff = 1;

    public ?string $from = null;

    public ?string $through = null;

    public ?string $approvedBy = null;

    public string $orientation = 'portrait';

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class) && SecurityMaintenanceResource::canViewAny()
            && (bool) auth()->user()?->can('hr.attendance');
    }

    public static function canViewComputation(): bool
    {
        return self::canAccess() && (bool) auth()->user()?->can('hr.manage');
    }

    public static function getNavigationItems(): array
    {
        $items = [];
        foreach (self::REPORTS as $key => $title) {
            if (in_array($key, ['computation', 'totals'], true) && ! self::canViewComputation()) {
                continue;
            }
            $items[] = NavigationItem::make($title)->group(SecurityMaintenanceResource::GROUP)->sort(30 + count($items))
                ->url(static::getUrl($key === 'dtr' ? [] : ['report' => $key]))
                ->isActiveWhen(fn (): bool => original_request()->routeIs(static::getRouteName())
                    && original_request()->query('report', 'dtr') === $key);
        }

        return $items;
    }

    public function mount(): void
    {
        $report = request()->query('report', 'dtr');
        abort_unless(is_string($report) && isset(self::REPORTS[$report]), 404);
        $this->report = $report;
        $this->hydrate();
        $this->month = today()->format('Y-m');
        $this->cutoff = today()->day <= 15 ? 1 : 2;
        $this->from = $this->usesDates() && $report === 'range' ? today()->startOfMonth()->toDateString() : today()->toDateString();
        $this->through = today()->toDateString();
        $this->orientation = in_array($report, ['computation', 'totals'], true) ? 'landscape' : 'portrait';
    }

    public function hydrate(): void
    {
        abort_unless(self::canAccess() && (! in_array($this->report, ['computation', 'totals'], true) || self::canViewComputation()), 403);
    }

    public function getTitle(): string
    {
        return self::REPORTS[$this->report];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Report filters')->columns(2)->schema([
                Select::make('designation')->options(SecurityMaintenanceType::class)->required()->live()
                    ->visible(fn (): bool => ! in_array($this->report, ['computation', 'totals'], true))
                    ->afterStateUpdated(fn (Set $set) => $set('personnelId', null)),
                SecurityMaintenanceResource::personnelPicker('personnelId', fn ($query) => $query->where('designation', $this->designation))
                    ->label('Guard / Maintenance')->placeholder('Everyone in this designation'),
                DatePicker::make('from')->label($this->report === 'daily' ? 'Date' : 'From')->required()->live()->visible($this->usesDates()),
                DatePicker::make('through')->label('To')->required()->live()->minDate(fn (): ?string => $this->from)->visible($this->report === 'range'),
                TextInput::make('month')->type('month')->required()->live()->visible(! $this->usesDates()),
                Select::make('cutoff')->label('Cut-off')->options([1 => '1st to 15th', 2 => '16th to end of month'])
                    ->required()->live()->visible(! $this->usesDates()),
                TextInput::make('approvedBy')->label('Approved by')->maxLength(160)->live()->visible($this->report === 'dtr'),
                Select::make('orientation')->label('Print orientation')->options(['portrait' => 'Portrait', 'landscape' => 'Landscape'])->required()->live(),
            ])->footerActions([
                Action::make('generate')->label($this->report === 'dtr' ? 'Generate DTR' : 'View report')
                    ->url(fn (): string => route('documents.security-maintenance-dtr', array_filter([
                        'designation' => $this->designation,
                        'personnel_id' => $this->personnelId,
                        'month' => $this->usesDates() ? null : $this->month,
                        'cutoff' => $this->usesDates() ? null : $this->cutoff,
                        'approved_by' => $this->approvedBy,
                        'report' => $this->report === 'dtr' ? null : $this->report,
                        'from' => $this->usesDates() ? $this->from : null,
                        'through' => $this->report === 'range' ? $this->through : null,
                        'orientation' => $this->report === 'dtr' && $this->orientation === 'portrait' ? null : $this->orientation,
                    ])))->openUrlInNewTab(),
            ]),
        ]);
    }

    private function usesDates(): bool
    {
        return in_array($this->report, ['daily', 'range'], true);
    }
}
