<?php

namespace App\Modules\Procurement\Filament\Pages;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Payroll\Enums\WarehouseRequestStatus;
use App\Modules\Payroll\Enums\WarehouseRequestType;
use App\Modules\Payroll\Filament\Pages\Warehousing;
use App\Modules\Payroll\Models\WarehouseRequest;
use App\Modules\Procurement\Enums\PurchaseOrderStatus;
use App\Modules\Procurement\Models\PurchaseDelivery;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Procurement\Models\PurchaseOrderLine;
use App\Modules\Procurement\Models\Supplier;
use App\Modules\Procurement\Services\PurchaseOrderService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Navigation\NavigationItem;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

use function Filament\Support\original_request;

class Procurement extends Page implements HasTable
{
    use InteractsWithTable;

    public const GROUP = 'Procurement';

    public const SCREENS = [
        'suppliers' => 'Suppliers',
        'purchase-orders' => 'Purchase Orders',
        'deliveries' => 'Deliveries',
    ];

    #[Locked]
    public string $screen = 'purchase-orders';

    #[Locked]
    public ?int $orderId = null;

    public static function permissionKey(string $screen): string
    {
        return 'procurement.'.$screen;
    }

    public static function canAccessScreen(string $screen): bool
    {
        return PageAccess::allowsPage(self::permissionKey($screen)) && (bool) auth()->user()?->can('procurement.view');
    }

    public static function canAccess(): bool
    {
        return collect(array_keys(self::SCREENS))->contains(self::canAccessScreen(...));
    }

    public static function getNavigationItems(): array
    {
        $items = [];
        if (Warehousing::canAccessScreen('procurement-requests')) {
            $items[] = NavigationItem::make('Purchase Requests')->group(self::GROUP)->sort(1)
                ->url(Warehousing::getUrl(['screen' => 'procurement-requests']))
                ->isActiveWhen(fn (): bool => original_request()->routeIs(Warehousing::getRouteName())
                    && original_request()->query('screen') === 'procurement-requests');
        }

        if (auth()->user()?->can('warehouse.process_department_requests') && Warehousing::canAccessScreen('department-requests')) {
            $items[] = NavigationItem::make('Warehouse Requests')->group(self::GROUP)->sort(1)
                ->url(Warehousing::getUrl(['screen' => WarehouseRequestType::Department->screen()]))
                ->isActiveWhen(fn (): bool => original_request()->routeIs(Warehousing::getRouteName())
                    && original_request()->query('screen') === WarehouseRequestType::Department->screen());
        }

        foreach (self::SCREENS as $screen => $label) {
            if (self::canAccessScreen($screen)) {
                $items[] = NavigationItem::make($label)->group(self::GROUP)->sort(match ($screen) {
                    'purchase-orders' => 3, 'deliveries' => 4, 'suppliers' => 5,
                })->url(self::getUrl(['screen' => $screen]))
                    ->isActiveWhen(fn (): bool => original_request()->routeIs(self::getRouteName())
                        && original_request()->query('screen', 'purchase-orders') === $screen);
            }
        }

        return $items;
    }

    public static function orderUrl(PurchaseOrder $order): string
    {
        return self::getUrl(['screen' => 'purchase-orders', 'order' => $order->id]);
    }

    public function mount(): void
    {
        $screen = request()->query('screen', 'purchase-orders');
        abort_unless(is_string($screen) && isset(self::SCREENS[$screen]), 404);
        $this->screen = $screen;
        $this->orderId = $screen === 'purchase-orders' ? (request()->integer('order') ?: null) : null;
        $this->hydrate();
    }

    public function hydrate(): void
    {
        abort_unless(self::canAccessScreen($this->screen), 403);
    }

    public function getTitle(): string
    {
        return self::SCREENS[$this->screen];
    }

    public function content(Schema $schema): Schema
    {
        if ($this->orderId === null) {
            return $schema->components([EmbeddedTable::make()]);
        }

        $order = PurchaseOrder::query()->with(['requisition', 'buyer', 'lines', 'deliveries.receiver', 'deliveries.lines.orderLine', 'deliveries.lines.movement'])
            ->findOrFail($this->orderId);

        return $schema->record($order)->components([
            Section::make($order->number())->headerActions([
                Action::make('allOrders')->label('All orders')->url(self::getUrl()),
                Action::make('print')->label('Print purchase order')->url(route('procurement.orders.print', $order))->openUrlInNewTab(),
            ])->schema($this->orderDetails($order)),
            EmbeddedTable::make(),
        ]);
    }

    public function table(Table $table): Table
    {
        return match ($this->screen) {
            'suppliers' => $this->suppliers($table),
            'purchase-orders' => $this->orders($table),
            'deliveries' => $this->deliveries($table),
        };
    }

    public static function createOrderAction(): Action
    {
        return Action::make('createOrder')->label('Create purchase order')
            ->authorize(fn (): bool => self::canAccessScreen('purchase-orders') && auth()->user()->can('procurement.manage'))
            ->visible(fn (WarehouseRequest $record): bool => $record->status === WarehouseRequestStatus::Approved
                && $record->purchaseOrder === null && $record->selectedQuotation?->isCurrent() === true)
            ->modalDescription(function (WarehouseRequest $record): string {
                $quote = $record->selectedQuotation;

                return $quote ? $quote->supplier->name.' · '.$quote->reference.' · ₱'.number_format($quote->total, 2) : '';
            })
            ->fillForm(fn (WarehouseRequest $record): array => [
                'quotation_id' => $record->selected_quotation_id,
                'expected_on' => $record->selectedQuotation?->delivery_days === null
                    ? null : today()->addDays($record->selectedQuotation->delivery_days)->toDateString(),
                'terms' => $record->selectedQuotation?->terms,
            ])
            ->schema([
                Hidden::make('quotation_id')->required(),
                DatePicker::make('expected_on')->label('Expected delivery')->minDate(today()),
                Textarea::make('terms')->label('Terms and delivery instructions')->trim()->maxLength(1500),
            ])
            ->action(function (WarehouseRequest $record, array $data, Action $action): void {
                self::run($action, fn () => app(PurchaseOrderService::class)->create($record, $data, auth()->user()), 'Purchase order created');
            });
    }

    private function suppliers(Table $table): Table
    {
        return $table->query(Supplier::query())->defaultSort('name')->columns([
            TextColumn::make('code')->searchable()->sortable(),
            TextColumn::make('name')->searchable()->sortable(),
            TextColumn::make('contact_name')->placeholder('—'),
            TextColumn::make('email')->placeholder('—'),
            TextColumn::make('phone')->placeholder('—'),
            TextColumn::make('address')->wrap()->toggleable(isToggledHiddenByDefault: true),
            IconColumn::make('is_active')->label('Active')->boolean(),
        ])->filters([TernaryFilter::make('is_active')->label('Active')])->headerActions([
            CreateAction::make()->label('Add supplier')->authorize('procurement.manage')->schema($this->supplierFields(...)),
        ])->recordActions([
            EditAction::make()->authorize('procurement.manage')->schema($this->supplierFields(...)),
        ]);
    }

    private function supplierFields(): array
    {
        return [
            TextInput::make('code')->required()->trim()->maxLength(30)->unique(ignoreRecord: true),
            TextInput::make('name')->required()->trim()->maxLength(150),
            TextInput::make('contact_name')->trim()->maxLength(150),
            TextInput::make('email')->email()->trim()->maxLength(255),
            TextInput::make('phone')->tel()->trim()->maxLength(40),
            Textarea::make('address')->trim()->maxLength(1500),
            Toggle::make('is_active')->label('Active')->default(true),
        ];
    }

    private function orders(Table $table): Table
    {
        return $table->query(PurchaseOrder::query()->with('requisition')
            ->when($this->orderId !== null, fn (Builder $orders): Builder => $orders->whereKey($this->orderId)))
            ->defaultSort('id', 'desc')->columns([
                TextColumn::make('number')->label('Order')->state(fn (PurchaseOrder $record): string => $record->number())
                    ->url(self::orderUrl(...))->searchable(query: function (Builder $query, string $search): Builder {
                        if (preg_match('/^(?:PO-\d{4}-)?0*(\d{1,15})$/i', $search, $parts)) {
                            return $query->whereKey((int) $parts[1]);
                        }

                        return $query->whereRaw('1 = 0');
                    }),
                TextColumn::make('supplier_name')->label('Supplier')->searchable(),
                TextColumn::make('ordered_on')->date()->sortable(),
                TextColumn::make('expected_on')->label('Expected delivery')->date()->sortable()->placeholder('—'),
                TextColumn::make('status')->badge(),
                TextColumn::make('total')->money('PHP'),
            ])->filters([SelectFilter::make('status')->options(PurchaseOrderStatus::class)])->headerActions([
                Action::make('approvedRequests')->label('Purchase requests')->visible(fn (): bool => Warehousing::canAccessScreen('procurement-requests'))
                    ->url(Warehousing::getUrl(['screen' => 'procurement-requests'])),
            ])->recordActions([
                Action::make('viewOrder')->label('View')->url(self::orderUrl(...)),
                Action::make('receive')->label('Record delivery')->authorize('warehouse.manage')
                    ->visible(fn (PurchaseOrder $record): bool => $record->status->isOpen())
                    ->schema($this->deliveryFields(...))
                    ->action(function (PurchaseOrder $record, array $data, Action $action): void {
                        self::run($action, fn () => app(PurchaseOrderService::class)->receive($record, $data, auth()->user()), 'Delivery recorded');
                    }),
                Action::make('cancel')->label('Cancel order')->color('danger')->authorize('procurement.manage')
                    ->visible(fn (PurchaseOrder $record): bool => $record->status === PurchaseOrderStatus::Ordered)
                    ->schema([Textarea::make('reason')->required()->trim()->maxLength(1500)])
                    ->action(function (PurchaseOrder $record, array $data, Action $action): void {
                        self::run($action, fn () => app(PurchaseOrderService::class)->cancel($record, $data['reason'], auth()->user()), 'Purchase order cancelled');
                    }),
            ]);
    }

    private function deliveryFields(PurchaseOrder $record): array
    {
        return [
            TextInput::make('reference')->label('Delivery receipt reference')->required()->trim()->maxLength(100),
            DatePicker::make('delivered_on')->label('Delivery date')->required()->default(today())->minDate($record->ordered_on)->maxDate(today()),
            Section::make('Quantities received')->description('Leave an item blank if it did not arrive.')->schema(
                $record->lines()->whereColumn('received_quantity', '<', 'quantity')->get()->map(fn (PurchaseOrderLine $line): TextInput => TextInput::make('quantities.'.$line->id)->label("{$line->item_name} · {$line->remainingQuantity()} {$line->unit} outstanding")
                    ->integer()->minValue(0)->maxValue($line->remainingQuantity()))->all(),
            ),
            Textarea::make('notes')->trim()->maxLength(1500),
        ];
    }

    private function deliveries(Table $table): Table
    {
        return $table->query(PurchaseDelivery::query()->with(['order', 'receiver'])->withCount('lines'))
            ->defaultSort('id', 'desc')->columns([
                TextColumn::make('reference')->label('Delivery receipt')->searchable(),
                TextColumn::make('delivered_on')->date()->sortable(),
                TextColumn::make('order_number')->label('Order')->state(fn (PurchaseDelivery $record): string => $record->order->number())
                    ->url(fn (PurchaseDelivery $record): ?string => self::canAccessScreen('purchase-orders') ? self::orderUrl($record->order) : null),
                TextColumn::make('order.supplier_name')->label('Supplier')->searchable(),
                TextColumn::make('receiver.name')->label('Received by')->placeholder('—'),
                TextColumn::make('lines_count')->label('Items received')->numeric(),
                TextColumn::make('notes')->wrap()->placeholder('—'),
            ]);
    }

    private function orderDetails(PurchaseOrder $order): array
    {
        return [
            Section::make()->columns(3)->schema([
                TextEntry::make('supplier_name')->label('Supplier'),
                TextEntry::make('status')->badge(),
                TextEntry::make('total')->money('PHP'),
                TextEntry::make('ordered_on')->date(),
                TextEntry::make('expected_on')->label('Expected delivery')->date()->placeholder('—'),
                TextEntry::make('buyer.name')->label('Ordered by')->placeholder('—'),
                TextEntry::make('purchase_request')->label('Purchase request')->state($order->requisition->number())
                    ->url(Warehousing::canAccessScreen('procurement-requests') ? Warehousing::requestUrl($order->requisition) : null),
                TextEntry::make('quotation_reference')->placeholder('—')
                    ->url($order->procurement_quotation_id !== null && Canvassing::canAccess() ? Canvassing::requestUrl($order->requisition) : null),
                TextEntry::make('terms')->placeholder('—'),
                TextEntry::make('cancellation_reason')->visible($order->status === PurchaseOrderStatus::Cancelled),
            ]),
            RepeatableEntry::make('lines')->label('Ordered items')->columns(5)->schema([
                TextEntry::make('item_name')->label('Item'),
                TextEntry::make('quantity')->label('Ordered')->formatStateUsing(fn (int $state, PurchaseOrderLine $record): string => "{$state} {$record->unit}"),
                TextEntry::make('received_quantity')->label('Received')->numeric(),
                TextEntry::make('unit_cost')->money('PHP'),
                TextEntry::make('total')->money('PHP'),
            ]),
            RepeatableEntry::make('deliveries')->label('Delivery history')->columns(3)->schema([
                TextEntry::make('reference'),
                TextEntry::make('delivered_on')->date(),
                TextEntry::make('receiver.name')->label('Received by')->placeholder('—'),
                TextEntry::make('notes')->placeholder('—')->columnSpanFull(),
                RepeatableEntry::make('lines')->label('Items received')->columnSpanFull()->columns(3)->schema([
                    TextEntry::make('orderLine.item_name')->label('Item'),
                    TextEntry::make('quantity')->numeric(),
                    TextEntry::make('movement.balance_after')->label('Warehouse balance after receipt')->numeric(),
                ]),
            ]),
        ];
    }

    private static function run(Action $action, \Closure $operation, string $success): void
    {
        try {
            $operation();
        } catch (ValidationException $exception) {
            Notification::make()->danger()->title('Unable to save')->body(collect($exception->errors())->flatten()->first())->send();
            $action->halt();
        }

        Notification::make()->success()->title($success)->send();
    }
}
