<?php

namespace App\Modules\Payroll\Filament\Pages;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Payroll\Services\RemittanceService;
use App\Support\Filament\InSidebarSection;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/** Payroll > Remittance Reports: a month's SSS, PhilHealth, Pag-IBIG or withholding tax from posted payroll. */
class RemittanceReports extends Page
{
    use InSidebarSection;

    protected static string|UnitEnum|null $navigationGroup = 'Payroll';

    protected static ?string $navigationParentItem = 'Reports';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Remittance Reports';

    protected static ?string $title = 'Remittance Reports';

    protected static ?string $slug = 'payroll/remittances';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingLibrary;

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class) && (bool) auth()->user()?->can('payroll.view');
    }

    public function mount(): void
    {
        $this->form->fill(['type' => 'sss', 'month' => now()->month, 'year' => now()->year]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Grid::make(3)->schema([
                Select::make('type')->label('Report')->options(RemittanceService::TYPES)->required()->live()->selectablePlaceholder(false),
                Select::make('month')->options(collect(range(1, 12))->mapWithKeys(fn (int $m) => [$m => now()->startOfYear()->month($m)->format('F')])->all())
                    ->required()->live()->selectablePlaceholder(false),
                TextInput::make('year')->numeric()->required()->live(debounce: 500),
            ]),
        ]);
    }

    /** @return array{type: string, year: int, month: int} */
    public function filters(): array
    {
        return ['type' => (string) ($this->data['type'] ?? 'sss'), 'year' => (int) ($this->data['year'] ?? now()->year), 'month' => (int) ($this->data['month'] ?? now()->month)];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedSchema::make('form'),
            Actions::make([
                Action::make('print')->label('Print')->icon(Heroicon::OutlinedPrinter)->color('gray')
                    ->url(fn () => route('payroll-documents.remittance', $this->filters()), shouldOpenInNewTab: true),
            ]),
            View::make('payroll::remittance')->viewData(fn () => ['report' => app(RemittanceService::class)->report(...$this->filters())]),
        ]);
    }
}
