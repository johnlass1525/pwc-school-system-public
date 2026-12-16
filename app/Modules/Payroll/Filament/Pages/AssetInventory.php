<?php

namespace App\Modules\Payroll\Filament\Pages;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\HR\Models\Employee;
use App\Modules\Payroll\Enums\AssetStatus;
use App\Modules\Payroll\Enums\StockMovementType;
use App\Modules\Payroll\Models\Asset;
use App\Modules\Payroll\Models\InventoryItem;
use App\Modules\Payroll\Models\StockMovement;
use App\Modules\Payroll\Services\StockMovementService;
use App\Modules\Procurement\Filament\Pages\Procurement;
use App\Modules\Registrar\Models\Room;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;

use function Filament\Support\original_request;

class AssetInventory extends Page implements HasTable
{
    use InteractsWithTable;

    public const GROUP = 'Asset & Inventory';

    public const SCREENS = [
        'asset-register' => 'Asset Register',
        'inventory-items' => 'Inventory Items',
        'stock-movements' => 'Stock Movements',
    ];

    protected static ?string $slug = 'payroll/asset-inventory';

    #[Locked]
    public string $screen = 'asset-register';

    #[Url(as: 'filters')]
    public ?array $tableFilters = null;

    public static function permissionKey(string $screen): string
    {
        return 'payroll.inventory.'.$screen;
    }

    public static function canAccess(): bool
    {
        return collect(array_keys(self::SCREENS))->contains(self::canAccessScreen(...));
    }

    public static function canAccessScreen(string $screen): bool
    {
        $user = auth()->user();

        return PageAccess::allowsPage(self::permissionKey($screen)) && $user !== null
            && ($user->can('payroll.view') || ($screen === 'stock-movements' && $user->can('warehouse.manage')));
    }

    public static function getNavigationItems(): array
    {
        $items = [];
        foreach (self::SCREENS as $screen => $label) {
            if (! self::canAccessScreen($screen)) {
                continue;
            }

            $items[] = NavigationItem::make($label)->group(self::GROUP)->url(self::getUrl(['screen' => $screen]))
                ->isActiveWhen(fn (): bool => original_request()->routeIs(self::getRouteName())
                    && original_request()->query('screen', 'asset-register') === $screen);
        }

        return $items;
    }

    public function mount(): void
    {
        $screen = request()->query('screen', 'asset-register');
        abort_unless(is_string($screen) && isset(self::SCREENS[$screen]), 404);
        $this->screen = $screen;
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

    public function getSubheading(): ?string
    {
        return match ($this->screen) {
            'inventory-items' => 'Stock on hand is updated when a movement is recorded.',
            'stock-movements' => 'Record receipts, issues, and adjustments. The balance shown on each row is the balance after posting.',
            default => null,
        };
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return match ($this->screen) {
            'asset-register' => $this->assetsTable($table),
            'inventory-items' => $this->itemsTable($table),
            'stock-movements' => $this->movementsTable($table),
        };
    }

    private function canManageRecords(): bool
    {
        return self::canAccessScreen($this->screen) && (bool) auth()->user()?->can('payroll.manage');
    }

    private function assetsTable(Table $table): Table
    {
        return $table->query(Asset::query()->with(['room', 'department', 'custodian']))->defaultSort('asset_tag')
            ->columns([
                TextColumn::make('asset_tag')->label('Asset tag')->searchable()->sortable(),
                TextColumn::make('name')->label('Asset')->searchable()->wrap(),
                TextColumn::make('category')->searchable(),
                TextColumn::make('serial_number')->searchable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('status')->badge(),
                TextColumn::make('condition')->formatStateUsing(fn (string $state): string => ucfirst($state))->placeholder('—'),
                TextColumn::make('room.label')->label('Location')->placeholder('—')->wrap(),
                TextColumn::make('department.name')->label('Office / department')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('custodian.full_name')->label('Custodian')->placeholder('Unassigned'),
                TextColumn::make('acquisition_cost')->money('PHP')->toggleable(isToggledHiddenByDefault: true),
            ])->filters([
                SelectFilter::make('status')->options(AssetStatus::class),
                SelectFilter::make('department')->label('Office / department')->relationship('department', 'name')->searchable(),
            ])->headerActions([
                CreateAction::make()->label('Add asset')->authorize($this->canManageRecords(...))->schema($this->assetFields(...)),
            ])->recordActions([
                ViewAction::make()->schema($this->assetFields(...)),
                EditAction::make()->authorize($this->canManageRecords(...))->schema($this->assetFields(...)),
            ]);
    }

    private function assetFields(): array
    {
        return [
            TextInput::make('asset_tag')->required()->trim()->maxLength(50)->unique(ignoreRecord: true),
            TextInput::make('name')->required()->trim()->maxLength(150),
            TextInput::make('category')->required()->trim()->maxLength(100),
            TextInput::make('serial_number')->trim()->maxLength(100),
            DatePicker::make('acquired_on')->label('Acquisition date')->maxDate(today()),
            TextInput::make('acquisition_cost')->numeric()->minValue(0)->maxValue('9999999999.99')->step(0.01)->rule('decimal:0,2')->prefix('₱'),
            Select::make('status')->options(AssetStatus::class)->required()->default(AssetStatus::Available->value),
            Select::make('condition')->options(['new' => 'New', 'good' => 'Good', 'fair' => 'Fair', 'poor' => 'Poor', 'unserviceable' => 'Unserviceable']),
            self::roomField('Location'),
            $this->departmentField(),
            Select::make('custodian_id')->relationship('custodian', 'last_name')
                ->searchable(['employee_no', 'first_name', 'last_name'])->label('Custodian')
                ->getOptionLabelFromRecordUsing(fn (Employee $employee): string => "{$employee->employee_no} · {$employee->full_name}"),
            Textarea::make('notes')->maxLength(1500)->columnSpanFull(),
        ];
    }

    private function itemsTable(Table $table): Table
    {
        return $table->query(InventoryItem::query()->with('room'))->defaultSort('sku')
            ->columns([
                TextColumn::make('sku')->label('Item code')->searchable()->sortable(),
                TextColumn::make('name')->label('Item')->searchable()->wrap(),
                TextColumn::make('category')->searchable(),
                TextColumn::make('unit'),
                TextColumn::make('on_hand')->label('On hand')->numeric()->sortable()->badge()
                    ->color(fn (InventoryItem $record): string => $record->is_active && $record->on_hand <= $record->reorder_level ? 'warning' : 'gray'),
                TextColumn::make('reserved')->numeric(),
                TextColumn::make('available')->state(fn (InventoryItem $record): int => $record->availableQuantity())->numeric(),
                TextColumn::make('reorder_level')->numeric(),
                TextColumn::make('room.label')->label('Storage location')->placeholder('—')->wrap(),
                IconColumn::make('is_active')->label('Active')->boolean(),
            ])->filters([
                Filter::make('low_stock')->label('Low stock')->query(fn (Builder $query): Builder => $query
                    ->where('is_active', true)->whereColumn('on_hand', '<=', 'reorder_level')),
            ])->headerActions([
                CreateAction::make()->label('Add item')->authorize($this->canManageRecords(...))->schema(self::itemFields(...)),
            ])->recordActions([
                EditAction::make()->authorize($this->canManageRecords(...))->schema(self::itemFields(...)),
                Action::make('stockHistory')->label('Stock history')->icon(Heroicon::OutlinedClock)
                    ->visible(fn (): bool => self::canAccessScreen('stock-movements'))
                    ->url(fn (InventoryItem $record): string => self::getUrl([
                        'screen' => 'stock-movements', 'filters' => ['inventory_item_id' => ['value' => $record->id]],
                    ])),
            ]);
    }

    public static function itemFields(): array
    {
        return [
            TextInput::make('sku')->label('Item code')->required()->trim()->maxLength(50)->unique(ignoreRecord: true),
            TextInput::make('name')->required()->trim()->maxLength(150),
            TextInput::make('category')->required()->trim()->maxLength(100),
            TextInput::make('unit')->label('Unit of measure')->required()->trim()->maxLength(30)->placeholder('e.g. piece, box, ream'),
            TextInput::make('reorder_level')->integer()->required()->default(0)->minValue(0)->maxValue(InventoryItem::MAX_QUANTITY),
            self::roomField('Storage location'),
            Toggle::make('is_active')->label('Active')->default(true),
        ];
    }

    private function movementsTable(Table $table): Table
    {
        return $table->query(StockMovement::query()->with(['item', 'department', 'recorder', 'warehouseRequestLine.request', 'purchaseDeliveryLine.delivery.order.requisition']))->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('moved_on')->label('Movement date')->date()->sortable(),
                TextColumn::make('item.name')->label('Item')->searchable()->description(fn (StockMovement $record): string => $record->item->sku),
                TextColumn::make('type')->badge(),
                TextColumn::make('quantity')->numeric()->alignEnd(),
                TextColumn::make('balance_after')->label('Balance after posting')->numeric()->alignEnd(),
                TextColumn::make('department.name')->label('Office / department')->placeholder('—'),
                TextColumn::make('reference')->searchable()->placeholder('—'),
                TextColumn::make('warehouse_request')->label('Warehouse request')
                    ->state(fn (StockMovement $record): ?string => ($record->warehouseRequestLine?->request
                        ?? $record->purchaseDeliveryLine?->delivery?->order?->requisition)?->number())
                    ->url(function (StockMovement $record): ?string {
                        $request = $record->warehouseRequestLine?->request
                            ?? $record->purchaseDeliveryLine?->delivery?->order?->requisition;

                        return $request !== null && Warehousing::canAccessScreen($request->type->screen())
                            ? Warehousing::requestUrl($request) : null;
                    })->placeholder('—'),
                TextColumn::make('purchase_order')->label('Purchase order')
                    ->state(fn (StockMovement $record): ?string => $record->purchaseDeliveryLine?->delivery?->order?->number())
                    ->url(fn (StockMovement $record): ?string => $record->purchaseDeliveryLine?->delivery?->order !== null
                        && Procurement::canAccessScreen('purchase-orders') ? Procurement::orderUrl($record->purchaseDeliveryLine->delivery->order) : null)
                    ->placeholder('—'),
                TextColumn::make('recorder.name')->label('Recorded by')->placeholder('—'),
                TextColumn::make('notes')->placeholder('—')->wrap()->toggleable(isToggledHiddenByDefault: true),
            ])->filters([
                SelectFilter::make('inventory_item_id')->label('Item')->relationship('item', 'name')->searchable(),
                SelectFilter::make('type')->options(StockMovementType::class),
                Filter::make('date_range')->schema([
                    DatePicker::make('from'), DatePicker::make('through')->afterOrEqual('from'),
                ])->query(fn (Builder $query, array $data): Builder => $query
                    ->when($data['from'] ?? null, fn (Builder $rows, string $date): Builder => $rows->whereDate('moved_on', '>=', $date))
                    ->when($data['through'] ?? null, fn (Builder $rows, string $date): Builder => $rows->whereDate('moved_on', '<=', $date))),
            ])->headerActions([
                CreateAction::make()->label('Record movement')->authorize($this->canManageRecords(...))->schema($this->movementFields(...))
                    ->using($this->recordMovement(...)),
            ]);
    }

    private function movementFields(): array
    {
        return [
            Select::make('inventory_item_id')->label('Inventory item')->required()
                ->relationship('item', 'name', fn (Builder $query): Builder => $query->where('is_active', true))
                ->searchable(['sku', 'name'])->getOptionLabelFromRecordUsing(fn (InventoryItem $item): string =>
                    "{$item->sku} · {$item->name} ({$item->on_hand} {$item->unit} on hand)"),
            Select::make('type')->options(StockMovementType::class)->required()->live(),
            DatePicker::make('moved_on')->label('Movement date')->required()->default(today())->maxDate(today()),
            TextInput::make('quantity')->integer()->required()->minValue(1)->maxValue(InventoryItem::MAX_QUANTITY),
            $this->departmentField(),
            TextInput::make('reference')->trim()->maxLength(100),
            Textarea::make('notes')->trim()->maxLength(1500)->columnSpanFull()
                ->required(function (Get $get): bool {
                    $type = $get('type');
                    if (is_string($type)) {
                        $type = StockMovementType::tryFrom($type);
                    }

                    return $type instanceof StockMovementType && $type->requiresNote();
                }),
        ];
    }

    private function recordMovement(array $data): StockMovement
    {
        abort_unless($this->screen === 'stock-movements' && $this->canManageRecords(), 403);
        try {
            return app(StockMovementService::class)->record($data, auth()->user());
        } catch (ValidationException $exception) {
            $path = $this->getMountedActionSchema()->getStatePath();
            throw ValidationException::withMessages(collect($exception->errors())->mapWithKeys(
                fn (array $messages, string $field): array => ["{$path}.{$field}" => $messages],
            )->all());
        }
    }

    private static function roomField(string $label): Select
    {
        return Select::make('room_id')->label($label)->relationship('room', 'code')
            ->searchable(['code', 'name', 'building'])->getOptionLabelFromRecordUsing(fn (Room $room): string => $room->label);
    }

    private function departmentField(): Select
    {
        return Select::make('department_id')->label('Office / department')->relationship('department', 'name')->searchable();
    }
}
