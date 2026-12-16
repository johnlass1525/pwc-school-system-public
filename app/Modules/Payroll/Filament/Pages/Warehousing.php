<?php

namespace App\Modules\Payroll\Filament\Pages;

use App\Models\User;
use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Payroll\Enums\SupplyReport;
use App\Modules\Payroll\Enums\WarehouseRequestStatus;
use App\Modules\Payroll\Enums\WarehouseRequestType;
use App\Modules\Payroll\Filament\WarehouseRequestForm;
use App\Modules\Payroll\Models\InventoryItem;
use App\Modules\Payroll\Models\WarehouseRequest;
use App\Modules\Payroll\Models\WarehouseRequestLine;
use App\Modules\Payroll\Services\WarehouseService;
use App\Modules\Procurement\Filament\Pages\Canvassing;
use App\Modules\Procurement\Filament\Pages\Procurement;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Navigation\NavigationItem;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Section;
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

class Warehousing extends Page implements HasTable
{
    use InteractsWithTable;

    public const SECTION = 'Warehousing';

    public const SCREENS = [
        'warehouse-stock' => 'Warehouse Stock',
        'department-requests' => 'Department Requests',
        'procurement-requests' => 'Procurement Requests',
    ];

    protected static ?string $slug = 'asset-inventory/warehousing';

    #[Locked]
    public string $screen = 'warehouse-stock';

    #[Locked]
    public ?int $requestId = null;

    #[Url(as: 'filters')]
    public ?array $tableFilters = null;

    public static function permissionKey(string $screen): string
    {
        return 'warehouse.'.$screen;
    }

    public static function canAccess(): bool
    {
        return collect(array_keys(self::SCREENS))->contains(self::canAccessScreen(...));
    }

    public static function canAccessScreen(string $screen): bool
    {
        $user = auth()->user();

        return PageAccess::allowsPage(self::permissionKey($screen)) && $user !== null && $user->can('warehouse.view')
            && ($screen !== 'department-requests' || $user->can('warehouse.request') || WarehouseRequestType::Department->canReview($user));
    }

    public static function getNavigationItems(): array
    {
        $children = [];
        foreach (self::SCREENS as $screen => $label) {
            if (self::canAccessScreen($screen)) {
                $children[] = NavigationItem::make($label)->url(self::getUrl(['screen' => $screen]))
                    ->isActiveWhen(fn (): bool => original_request()->routeIs(self::getRouteName())
                        && original_request()->query('screen', 'warehouse-stock') === $screen);
            }
        }

        $reports = SupplyReports::navigation(SupplyReport::WAREHOUSE, AssetInventory::GROUP, 20);
        if ($reports !== null) {
            $children[] = $reports;
        }

        return $children === [] ? [] : [
            NavigationItem::make(self::SECTION)->group(AssetInventory::GROUP)->sort(10)->icon(Heroicon::OutlinedBuildingStorefront)
                ->extraAttributes(['data-sidebar-section' => 'warehousing'])->childItems($children),
        ];
    }

    public static function requestUrl(WarehouseRequest $request): string
    {
        return self::getUrl(['screen' => $request->type->screen(), 'request' => $request->id]);
    }

    public function mount(): void
    {
        $screen = request()->query('screen', 'warehouse-stock');
        abort_unless(is_string($screen) && isset(self::SCREENS[$screen]), 404);
        $this->screen = $screen;
        $this->requestId = request()->integer('request') ?: null;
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

    public function getSubheading(): string
    {
        return match ($this->screen) {
            'warehouse-stock' => 'Available stock excludes quantities held for department requests.',
            'department-requests' => WarehouseRequestType::Department->canReview(auth()->user()) || app(WarehouseService::class)->departmentFor(auth()->user()) !== null
                ? 'Approved requests reserve stock. Issuing an approved request records the stock movement.'
                : 'Your staff account needs an active employee record with a department to request items.',
            'procurement-requests' => 'Request supplies for the warehouse. Compare supplier quotations in Procurement before ordering. Recorded deliveries add to stock.',
        };
    }

    public function content(Schema $schema): Schema
    {
        if ($this->requestId !== null && $this->screen !== 'warehouse-stock') {
            $type = $this->screen === 'department-requests' ? WarehouseRequestType::Department : WarehouseRequestType::Procurement;
            $record = $this->requestQuery($type, auth()->user())->find($this->requestId);

            if ($record !== null) {
                return $schema->record($record)->components([
                    Section::make($record->number())->headerActions([
                        Action::make('backToRequests')->label('All requests')->url(self::getUrl(['screen' => $this->screen])),
                    ])->schema($this->requestDetails($record)),
                    EmbeddedTable::make(),
                ]);
            }
        }

        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return match ($this->screen) {
            'warehouse-stock' => $this->stockTable($table),
            'department-requests' => $this->requestsTable($table, WarehouseRequestType::Department),
            'procurement-requests' => $this->requestsTable($table, WarehouseRequestType::Procurement),
        };
    }

    private function stockTable(Table $table): Table
    {
        return $table->query(InventoryItem::query()->with('room')
            ->when(! auth()->user()->can('warehouse.manage'), fn (Builder $items): Builder => $items->where('is_active', true)))
            ->defaultSort('sku')->columns([
                TextColumn::make('sku')->label('Item code')->searchable()->sortable(),
                TextColumn::make('name')->label('Item')->searchable()->wrap(),
                TextColumn::make('unit'),
                TextColumn::make('on_hand')->numeric(),
                TextColumn::make('reserved')->numeric(),
                TextColumn::make('available')->state(fn (InventoryItem $item): int => $item->availableQuantity())->numeric()->badge(),
                TextColumn::make('room.label')->label('Storage location')->placeholder('—'),
                IconColumn::make('is_active')->label('Active')->boolean(),
            ])->headerActions([
                CreateAction::make()->label('Add stock item')->authorize('warehouse.manage')->schema(AssetInventory::itemFields(...)),
            ])->recordActions([
                EditAction::make()->authorize('warehouse.manage')->schema(AssetInventory::itemFields(...)),
            ]);
    }

    private function requestsTable(Table $table, WarehouseRequestType $type): Table
    {
        $actor = auth()->user();
        $departmentRequest = $type === WarehouseRequestType::Department;
        $requests = $this->requestQuery($type, $actor)->with(['department', 'requester', 'submitter', 'reviewer', 'purchaseOrder', 'selectedQuotation.supplier', 'replenishments'])->withCount(['lines', 'quotations'])
            ->when($this->requestId !== null, fn (Builder $query): Builder => $query->whereKey($this->requestId));

        return $table->query($requests)->defaultSort('id', 'desc')->columns([
            TextColumn::make('number')->label('Request')->state(fn (WarehouseRequest $record): string => $record->number()),
            TextColumn::make('created_at')->label('Requested on')->dateTime('M j, Y g:i A')->sortable(),
            TextColumn::make('department.name')->label('Department')->placeholder('Shared warehouse'),
            TextColumn::make('requester.name')->label('Requested by')->placeholder('—'),
            TextColumn::make('filed_by')->label('Filed by')->toggleable(isToggledHiddenByDefault: true)
                ->state(fn (WarehouseRequest $record): ?string => $record->wasFiledOnBehalf() ? $record->submitter?->name : null)->placeholder('—'),
            TextColumn::make('lines_count')->label('Items')->numeric(),
            TextColumn::make('progress')->label('Status')->state(fn (WarehouseRequest $record): string => $record->progressLabel())->badge(),
            TextColumn::make('reviewer.name')->label('Reviewed by')->placeholder('—'),
            TextColumn::make('purchase_order')->label('Purchase order')->visible(! $departmentRequest)
                ->state(fn (WarehouseRequest $record): ?string => $record->purchaseOrder?->number())
                ->url(fn (WarehouseRequest $record): ?string => $record->purchaseOrder !== null && Procurement::canAccessScreen('purchase-orders')
                    ? Procurement::orderUrl($record->purchaseOrder) : null)->placeholder('—'),
        ])->filters([
            SelectFilter::make('status')->options(WarehouseRequestStatus::class),
            SelectFilter::make('department_id')->label('Department')->relationship('department', 'name')->visible($type->canManageQueue($actor)),
            Filter::make('request_id')->schema([TextInput::make('id')->label('Request ID')->integer()->minValue(1)])
                ->query(fn (Builder $query, array $data): Builder => $query->when($data['id'] ?? null, fn (Builder $rows, $id): Builder => $rows->whereKey($id))),
        ])->headerActions([
            CreateAction::make('fileForEmployee')->label('File for employee')->icon(Heroicon::OutlinedUserPlus)
                ->authorize(fn (): bool => $type->canManageQueue($actor))
                ->schema(fn (): array => WarehouseRequestForm::fields(allowNewItems: ! $departmentRequest, onBehalf: true))
                ->using(fn (array $data): WarehouseRequest => $this->submitRequest($type, $data, $actor, onBehalf: true))
                ->successNotificationTitle('Request filed for employee'),
            CreateAction::make()->label($departmentRequest ? 'Request items' : 'Request replenishment')
                ->authorize(fn (): bool => $type->canManageQueue($actor) || ($departmentRequest && app(WarehouseService::class)->departmentFor($actor) !== null))
                ->schema(fn (): array => WarehouseRequestForm::fields($type->canManageQueue($actor), allowNewItems: ! $departmentRequest))
                ->using(fn (array $data): WarehouseRequest => $this->submitRequest($type, $data, $actor)),
        ])->recordActions([
            Action::make('view')->label('View')->url(self::requestUrl(...)),
            ...$this->workflowActions($type, $actor),
        ]);
    }

    private function requestQuery(WarehouseRequestType $type, User $actor): Builder
    {
        $requests = WarehouseRequest::query()->where('type', $type);
        if ($type === WarehouseRequestType::Department && ! $type->canManageQueue($actor)) {
            $requests->where('department_id', app(WarehouseService::class)->departmentFor($actor) ?? 0);
        }

        return $requests;
    }

    private function requestDetails(WarehouseRequest $record): array
    {
        $record->loadMissing(['lines.item', 'lines.movement', 'requester', 'submitter', 'reviewer', 'completer', 'canceller', 'departmentRequest', 'replenishments', 'approvalEvents.actor']);

        return [
            Section::make()->columns(2)->schema([
                TextEntry::make('requester.name')->label('Requested by')->placeholder('—'),
                TextEntry::make('submitter.name')->label('Submitted by')->visible($record->wasFiledOnBehalf()),
                TextEntry::make('created_at')->label('Requested on')->dateTime(),
                TextEntry::make('department.name')->placeholder('Shared warehouse'),
                TextEntry::make('status')->badge(),
                TextEntry::make('source_request')->label('Linked department request')
                    ->state(fn (): ?string => $record->departmentRequest?->number())
                    ->visible($record->departmentRequest !== null)
                    ->url(fn (): ?string => self::canAccessScreen('department-requests') && $record->departmentRequest !== null
                        ? self::requestUrl($record->departmentRequest) : null),
                TextEntry::make('purpose')->placeholder('—')->columnSpanFull(),
            ]),
            RepeatableEntry::make('lines')->label('Requested items')->columns(4)->schema([
                TextEntry::make('item_name')->label('Item')->state(fn (WarehouseRequestLine $record): string => $record->displayName()),
                TextEntry::make('specifications')->placeholder('—')->visible($record->type === WarehouseRequestType::Procurement),
                TextEntry::make('quantity')->formatStateUsing(fn (int $state, WarehouseRequestLine $record): string => "{$state} {$record->unit}"),
                TextEntry::make('reserved_quantity')->label('Held for this request')->numeric()->visible($record->type === WarehouseRequestType::Department),
                TextEntry::make('movement.balance_after')->label('Stock after movement')->placeholder('—'),
            ]),
            RepeatableEntry::make('replenishments')->label('Related procurement requests')->columns(2)
                ->visible($record->replenishments->isNotEmpty() && self::canAccessScreen('procurement-requests'))->schema([
                    TextEntry::make('number')->label('Request')->state(fn (WarehouseRequest $record): string => $record->number())
                        ->url(self::requestUrl(...)),
                    TextEntry::make('progress')->label('Status')->state(fn (WarehouseRequest $record): string => $record->progressLabel())->badge(),
                ]),
            RepeatableEntry::make('approvalEvents')->label('Purchase approval history')->columns(4)
                ->visible($record->approvalEvents->isNotEmpty())->schema([
                    TextEntry::make('stage')->label('Step'),
                    TextEntry::make('decision'),
                    TextEntry::make('actor.name')->label('By')->placeholder('—'),
                    TextEntry::make('created_at')->label('Time')->dateTime(),
                    TextEntry::make('notes')->placeholder('—')->columnSpanFull(),
                ]),
            Section::make('Request history')->columns(2)->schema([
                TextEntry::make('reviewer.name')->label('Reviewed by')->placeholder('—'),
                TextEntry::make('reviewed_at')->dateTime()->placeholder('—'),
                TextEntry::make('review_notes')->placeholder('—')->columnSpanFull(),
                TextEntry::make('completer.name')->label('Issued / received by')->placeholder('—'),
                TextEntry::make('completed_at')->label('Issued / received on')->dateTime()->placeholder('—'),
                TextEntry::make('completion_reference')->label('Movement reference')->placeholder('—')->columnSpanFull(),
                TextEntry::make('canceller.name')->label('Cancelled by')->visible($record->cancelled_at !== null),
                TextEntry::make('cancelled_at')->dateTime()->visible($record->cancelled_at !== null),
            ]),
        ];
    }

    private function workflowActions(WarehouseRequestType $type, User $actor): array
    {
        $service = app(WarehouseService::class);
        $issue = $type === WarehouseRequestType::Department;

        return [
            ...($issue ? [
                Action::make('replenish')->label('Request replenishment')->authorize(fn (): bool => $type->canReview($actor) && self::canAccessScreen('procurement-requests'))
                    ->visible(fn (WarehouseRequest $record): bool => $record->status === WarehouseRequestStatus::Pending && ! $record->waits_for_purchase
                        && ! $record->replenishments->contains(fn (WarehouseRequest $purchase): bool => in_array($purchase->status, [WarehouseRequestStatus::Pending, WarehouseRequestStatus::Approved], true)))
                    ->fillForm(fn (WarehouseRequest $record): array => $this->replenishmentForm($record))
                    ->schema(fn (): array => WarehouseRequestForm::fields())
                    ->action(fn (WarehouseRequest $record, array $data, Action $action) => $this->runWorkflow($action,
                        fn () => $service->submit(WarehouseRequestType::Procurement, $data, $actor, $record), 'Procurement request submitted')),
            ] : []),
            Action::make('approve')->label('Approve')->color('success')->authorize(fn (): bool => $type->canReview($actor))
                ->visible(fn (WarehouseRequest $record): bool => $record->status === WarehouseRequestStatus::Pending
                    && $record->purchase_approval_stage === null && ! $record->hasOutstandingPurchase())
                ->schema([Textarea::make('review_notes')->label('Approval notes')->trim()->maxLength(1500)])
                ->action(fn (WarehouseRequest $record, array $data, Action $action) => $this->runWorkflow($action,
                    fn () => $service->review($record, $actor, true, $data['review_notes'] ?? null), 'Request approved')),
            Action::make('reject')->label('Reject')->color('danger')->authorize(fn (): bool => $type->canReview($actor))
                ->visible(fn (WarehouseRequest $record): bool => $record->status === WarehouseRequestStatus::Pending
                    && $record->purchase_approval_stage === null && ! $record->hasOutstandingPurchase())
                ->schema([Textarea::make('review_notes')->label('Reason')->trim()->required()->maxLength(1500)])
                ->action(fn (WarehouseRequest $record, array $data, Action $action) => $this->runWorkflow($action,
                    fn () => $service->review($record, $actor, false, $data['review_notes']), 'Request rejected')),
            ...($issue ? [
                Action::make('fulfill')->label('Issue stock')->authorize(fn (): bool => $type->canReview($actor))
                    ->visible(fn (WarehouseRequest $record): bool => $record->status === WarehouseRequestStatus::Approved)
                    ->schema([TextInput::make('completion_reference')->label('Document reference')->trim()->maxLength(100)])
                    ->action(fn (WarehouseRequest $record, array $data, Action $action) => $this->runWorkflow($action,
                        fn () => $service->fulfill($record, $actor, $data['completion_reference'] ?? null), 'Stock issued')),
            ] : [
                Action::make('canvass')->label('Canvassing')->visible(fn (): bool => Canvassing::canAccess())->url(Canvassing::requestUrl(...)),
                Procurement::createOrderAction(),
            ]),
            Action::make('cancelRequest')->label('Cancel request')->color('gray')->requiresConfirmation()
                ->authorize(fn (WarehouseRequest $record): bool => $service->canCancel($record, $actor))
                ->visible(fn (WarehouseRequest $record): bool => in_array($record->status, [WarehouseRequestStatus::Pending, WarehouseRequestStatus::Approved], true))
                ->action(fn (WarehouseRequest $record, Action $action) => $this->runWorkflow($action,
                    fn () => $service->cancel($record, $actor), 'Request cancelled')),
        ];
    }

    private function replenishmentForm(WarehouseRequest $request): array
    {
        $request->loadMissing('lines.item');

        return [
            'purpose' => 'Replenishment for '.$request->number(),
            'items' => $request->lines->filter(fn (WarehouseRequestLine $line): bool => $line->item->is_active && $line->quantity > $line->item->availableQuantity() + $line->reserved_quantity)
                ->map(fn (WarehouseRequestLine $line): array => [
                    'inventory_item_id' => $line->inventory_item_id,
                    'quantity' => $line->quantity - $line->item->availableQuantity() - $line->reserved_quantity,
                ])->values()->all(),
        ];
    }

    private function submitRequest(WarehouseRequestType $type, array $data, User $actor, bool $onBehalf = false): WarehouseRequest
    {
        $this->hydrate();
        try {
            return app(WarehouseService::class)->submit($type, $data, $actor, onBehalf: $onBehalf);
        } catch (ValidationException $exception) {
            $path = $this->getMountedActionSchema()->getStatePath();
            throw ValidationException::withMessages(collect($exception->errors())->mapWithKeys(
                fn (array $messages, string $field): array => ["{$path}.{$field}" => $messages],
            )->all());
        }
    }

    private function runWorkflow(Action $action, \Closure $operation, string $success): void
    {
        $this->hydrate();
        try {
            $operation();
        } catch (ValidationException $exception) {
            Notification::make()->danger()->title('Request could not be updated')
                ->body(collect($exception->errors())->flatten()->first())->send();
            $action->halt();
        }

        Notification::make()->success()->title($success)->send();
    }
}
