<?php

namespace App\Modules\Accounting\Filament\Pages;

use App\Models\User;
use App\Modules\Accounting\Models\Payment as PaymentModel;
use App\Modules\Accounting\Services\PaymentService;
use App\Modules\Accounts\Support\PageAccess;
use App\Support\Filament\InSidebarSection;
use BackedEnum;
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

/** Daily cash collection: ORs of a day or range, totals by payment method and cashier. */
class DailyCashCollection extends Page
{
    use InSidebarSection;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPresentationChartBar;

    protected static string|UnitEnum|null $navigationGroup = 'Fees & Assessment';

    /** First page of the Collections dropdown (SidebarSection). */
    protected static ?string $navigationParentItem = 'Collections';

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'Daily cash collection';

    protected static ?string $title = 'Daily cash collection';

    protected static ?string $slug = 'daily-cash-collection';

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class) && (bool) auth()->user()?->can('fees.view');
    }

    public function mount(): void
    {
        $this->form->fill(['from' => today()->toDateString(), 'to' => today()->toDateString(), 'cashier_id' => null]);
    }

    /** @return array{0: string, 1: string, 2: ?int} */
    public function range(): array
    {
        $from = $this->data['from'] ?: today()->toDateString();
        $to = $this->data['to'] ?: $from;

        return [min($from, $to), max($from, $to), ($this->data['cashier_id'] ?? null) ? (int) $this->data['cashier_id'] : null];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedSchema::make('form')]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Grid::make(['default' => 1, 'md' => 3])->schema([
                DatePicker::make('from')->label('From')->live()->maxDate(today()),
                DatePicker::make('to')->label('To')->live()->maxDate(today()),
                Select::make('cashier_id')->label('Cashier')->placeholder('All cashiers')->live()
                    ->options(fn () => User::query()->whereIn('id', PaymentModel::query()->select('received_by')->distinct())->orderBy('name')->pluck('name', 'id')),
            ]),
            Actions::make([
                Action::make('print')->label('Print collection report')->icon(Heroicon::OutlinedPrinter)->color('gray')
                    ->url(function () {
                        [$from, $to, $cashier] = $this->range();

                        return route('fees-documents.collection', array_filter(['from' => $from, 'to' => $to, 'cashier' => $cashier]));
                    }, shouldOpenInNewTab: true),
            ]),
            View::make('accounting::collection')->viewData(function () {
                [$from, $to, $cashier] = $this->range();

                return app(PaymentService::class)->collection($from, $to, $cashier);
            }),
        ]);
    }
}
