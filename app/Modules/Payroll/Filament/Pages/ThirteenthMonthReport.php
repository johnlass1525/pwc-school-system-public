<?php

namespace App\Modules\Payroll\Filament\Pages;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Payroll\Services\ThirteenthMonthReportService;
use App\Support\Filament\InSidebarSection;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/** Payroll > Reports > 13th Month Pay: each employee's basic earned by month, the 13th month accrued and paid per half. */
class ThirteenthMonthReport extends Page
{
    use InSidebarSection;

    protected static string|UnitEnum|null $navigationGroup = 'Payroll';

    protected static ?string $navigationParentItem = 'Reports';

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = '13th Month Pay';

    protected static ?string $title = '13th Month Pay';

    protected static ?string $slug = 'payroll/thirteenth-month';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGift;

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class) && (bool) auth()->user()?->can('payroll.view');
    }

    public function mount(): void
    {
        $this->form->fill(['year' => now()->year]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Grid::make(3)->schema([
                TextInput::make('year')->numeric()->required()->minValue(2000)->maxValue(2100)->live(debounce: 500),
            ]),
        ]);
    }

    public function year(): int
    {
        $year = (int) ($this->data['year'] ?? 0);

        return $year >= 2000 && $year <= 2100 ? $year : now()->year;
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedSchema::make('form'),
            Actions::make([
                Action::make('print')->label('Print')->icon(Heroicon::OutlinedPrinter)->color('gray')
                    ->url(fn () => route('payroll-documents.thirteenth-month', ['year' => $this->year()]), shouldOpenInNewTab: true),
                Action::make('excel')->label('Export to Excel')->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
                    ->url(fn () => route('payroll-documents.thirteenth-month-excel', ['year' => $this->year()])),
            ]),
            View::make('payroll::thirteenth-month')->viewData(fn () => ['report' => app(ThirteenthMonthReportService::class)->report($this->year())]),
        ]);
    }
}
