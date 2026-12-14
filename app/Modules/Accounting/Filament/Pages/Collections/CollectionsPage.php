<?php

namespace App\Modules\Accounting\Filament\Pages\Collections;

use App\Models\User;
use App\Modules\Accounting\Models\Payment;
use App\Modules\Accounting\Services\CollectionReportService;
use App\Modules\Accounts\Support\PageAccess;
use App\Support\Filament\InSidebarSection;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * A page of Fees & Assessment > Collections: period and cashier filters on top, a Print button for the PDF of the
 * same filters, then the report. Needs its page access and fees.view.
 */
abstract class CollectionsPage extends Page
{
    use InSidebarSection;

    protected static string|UnitEnum|null $navigationGroup = 'Fees & Assessment';

    protected static ?string $navigationParentItem = 'Collections';

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class) && (bool) auth()->user()?->can('fees.view');
    }

    public function mount(): void
    {
        $this->form->fill(['from' => today()->startOfMonth()->toDateString(), 'to' => today()->toDateString(), 'cashier_id' => null, ...$this->defaults()]);
    }

    /** @return array<string, mixed> */
    protected function defaults(): array
    {
        return [];
    }

    abstract protected function reportView(): string;

    /** @return array<string, mixed> */
    abstract protected function reportData(CollectionReportService $collections, array $filters): array;

    abstract protected function printRoute(): string;

    /** @return array<int, mixed> */
    protected function extraFields(): array
    {
        return [];
    }

    /** @return array<string, mixed> */
    public function filters(): array
    {
        return CollectionReportService::filtersFrom($this->data ?? []);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedSchema::make('form'),
            Actions::make([
                Action::make('print')->label('Print')->icon(Heroicon::OutlinedPrinter)->color('gray')
                    ->url(fn (): string => route($this->printRoute(), $this->filters()), shouldOpenInNewTab: true),
            ])->alignEnd(),
            View::make($this->reportView())->viewData(fn () => [...$this->reportData(app(CollectionReportService::class), $this->filters()), 'filters' => $this->filters()]),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Grid::make(['default' => 1, 'md' => 4])->schema([...$this->filterFields(), ...$this->extraFields()]),
        ]);
    }

    /** @return array<int, mixed> */
    protected function filterFields(): array
    {
        return [
            DatePicker::make('from')->label('From')->required()->live(),
            DatePicker::make('to')->label('To')->required()->live(),
            Select::make('cashier_id')->label('Cashier')->placeholder('All cashiers')->live()
                ->options(fn () => User::query()->whereIn('id', Payment::query()->select('received_by')->distinct())->orderBy('name')->pluck('name', 'id')),
        ];
    }
}
