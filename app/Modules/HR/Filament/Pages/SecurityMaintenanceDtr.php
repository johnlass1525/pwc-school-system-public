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
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;

use function Filament\Support\original_request;

class SecurityMaintenanceDtr extends Page
{
    protected static string|\UnitEnum|null $navigationGroup = SecurityMaintenanceResource::GROUP;

    protected static ?string $title = 'DTR Generator';

    public const REPORTS = [
        'guard-dtr' => 'Guard DTR Generator',
        'maintenance-dtr' => 'Maintenance DTR Generator',
        'daily' => 'Daily Attendance',
        'range' => 'Attendance by Date Range',
        'computation' => 'Guard Cutoff Computation',
        'totals' => 'Guard Cutoff Totals',
    ];

    #[Locked]
    public string $report = 'guard-dtr';

    public string $designation = 'guard';

    public int|string|null $personnelId = null;

    public ?string $month = null;

    public int|string $cutoff = 1;

    public ?string $from = null;

    public ?string $through = null;

    public ?string $approvedBy = null;

    public string $orientation = 'portrait';

    public int|string $cardsPerPage = 4;

    #[Locked]
    public ?string $dtrPreviewUrl = null;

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
                ->url(static::getUrl(['report' => $key]))
                ->isActiveWhen(fn (): bool => original_request()->routeIs(static::getRouteName())
                    && original_request()->query('report', 'guard-dtr') === $key);
        }

        return $items;
    }

    public function mount(): void
    {
        $report = request()->query('report', 'guard-dtr');
        if ($report === 'dtr') {
            $report = 'guard-dtr';
        }
        abort_unless(is_string($report) && isset(self::REPORTS[$report]), 404);
        $this->report = $report;
        $this->designation = (self::cardDesignation($report) ?? SecurityMaintenanceType::Guard)->value;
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
        $isCard = self::cardDesignation($this->report) !== null;

        return $schema->components([
            Section::make('Report filters')->columns(2)->schema([
                Select::make('designation')->options(SecurityMaintenanceType::class)->required()->live()
                    ->visible($this->usesDates())
                    ->afterStateUpdated(fn (Set $set) => $set('personnelId', null)),
                SecurityMaintenanceResource::personnelPicker('personnelId', fn ($query) => $query->where('designation', self::cardDesignation($this->report)?->value ?? $this->designation))
                    ->label(match (self::cardDesignation($this->report)) {
                        SecurityMaintenanceType::Guard => 'Security Guard',
                        SecurityMaintenanceType::Maintenance => 'Maintenance',
                        default => 'Guard / Maintenance',
                    })->placeholder('Everyone in this designation'),
                DatePicker::make('from')->label($this->report === 'daily' ? 'Date' : 'From')->required()->live()->visible($this->usesDates()),
                DatePicker::make('through')->label('To')->required()->live()->minDate(fn (): ?string => $this->from)->visible($this->report === 'range'),
                TextInput::make('month')->type('month')->required()->live()->visible(! $this->usesDates()),
                Select::make('cutoff')->label('Cut-off')->options([1 => '1st to 15th', 2 => '16th to end of month'])
                    ->required()->live()->visible(! $this->usesDates()),
                TextInput::make('approvedBy')->label('Approved by')->maxLength(160)->live()->visible(self::cardDesignation($this->report) !== null),
                Select::make('orientation')->label('Print orientation')->options(['portrait' => 'Portrait', 'landscape' => 'Landscape'])
                    ->required()->live()->visible(! $isCard),
                Select::make('cardsPerPage')->label('Cards per page')->options([4 => '4 cards', 2 => '2 cards'])
                    ->required()->live()->visible($isCard),
                Actions::make([
                    $isCard
                        ? Action::make('generate')->label('Generate DTR')->action(fn () => $this->generateDtr())
                        : Action::make('generate')->label('View report')
                            ->url(fn (): string => route('documents.security-maintenance-dtr', array_filter([
                                'designation' => $this->designation,
                                'personnel_id' => $this->personnelId,
                                'month' => $this->usesDates() ? null : $this->month,
                                'cutoff' => $this->usesDates() ? null : $this->cutoff,
                                'approved_by' => $this->approvedBy,
                                'report' => $this->report,
                                'from' => $this->usesDates() ? $this->from : null,
                                'through' => $this->report === 'range' ? $this->through : null,
                                'orientation' => $this->orientation,
                            ])))->openUrlInNewTab(),
                ])->key('dtrReportActions')->columnSpanFull(),
            ]),
            View::make('hr::documents.security-maintenance-dtr-preview')
                ->viewData(fn (): array => ['previewUrl' => $this->dtrPreviewUrl])
                ->visible(fn (): bool => $this->dtrPreviewUrl !== null),
        ]);
    }

    public function generateDtr(): void
    {
        $designation = self::cardDesignation($this->report);
        abort_unless($designation !== null && self::canAccess(), 403);
        $filters = $this->validate([
            'personnelId' => ['nullable', 'integer', 'min:1'],
            'month' => ['required', 'date_format:Y-m'],
            'cutoff' => ['required', 'integer', Rule::in([1, 2])],
            'approvedBy' => ['nullable', 'string', 'max:160'],
            'cardsPerPage' => ['required', 'integer', Rule::in([2, 4])],
        ]);

        $this->dtrPreviewUrl = route('documents.security-maintenance-dtr', [
            'designation' => $designation->value,
            'personnel_id' => $filters['personnelId'],
            'month' => $filters['month'],
            'cutoff' => $filters['cutoff'],
            'approved_by' => $filters['approvedBy'],
            'report' => $this->report,
            'cards_per_page' => $filters['cardsPerPage'],
        ], absolute: false);
    }

    public static function cardDesignation(string $report): ?SecurityMaintenanceType
    {
        return match ($report) {
            'guard-dtr' => SecurityMaintenanceType::Guard,
            'maintenance-dtr' => SecurityMaintenanceType::Maintenance,
            default => null,
        };
    }

    private function usesDates(): bool
    {
        return in_array($this->report, ['daily', 'range'], true);
    }
}
