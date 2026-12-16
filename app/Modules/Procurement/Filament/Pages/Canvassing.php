<?php

namespace App\Modules\Procurement\Filament\Pages;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Payroll\Enums\WarehouseRequestStatus;
use App\Modules\Payroll\Enums\WarehouseRequestType;
use App\Modules\Payroll\Filament\Pages\Warehousing;
use App\Modules\Payroll\Models\WarehouseRequest;
use App\Modules\Procurement\Enums\PurchaseApprovalStage;
use App\Modules\Procurement\Models\ProcurementQuotation;
use App\Modules\Procurement\Models\Supplier;
use App\Modules\Procurement\Services\PurchaseApprovalService;
use App\Modules\Procurement\Services\QuotationService;
use App\Modules\Procurement\Support\QuotationAttachment;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class Canvassing extends Page implements HasTable
{
    use InteractsWithTable;

    public const PERMISSION = 'procurement.canvassing';

    protected static string|\UnitEnum|null $navigationGroup = Procurement::GROUP;

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'procurement/canvassing';

    #[Locked]
    public ?int $requestId = null;

    public static function canAccess(): bool
    {
        return PageAccess::allowsPage(self::PERMISSION) && (bool) auth()->user()?->can('procurement.view');
    }

    public static function requestUrl(WarehouseRequest $request): string
    {
        return self::getUrl(['request' => $request->id]);
    }

    public function mount(): void
    {
        $this->requestId = request()->integer('request') ?: null;
        $this->hydrate();
    }

    public function hydrate(): void
    {
        abort_unless(self::canAccess(), 403);
    }

    public function content(Schema $schema): Schema
    {
        if ($this->requestId === null) {
            return $schema->components([EmbeddedTable::make()]);
        }

        $request = $this->requisition();

        return $schema->record($request)->components([
            Section::make($request->number())->key('canvassingRequest')->columns(3)->headerActions([
                Action::make('allRequests')->label('All purchase requests')->url(self::getUrl()),
                Action::make('printComparison')->label('Print comparison')->icon(Heroicon::OutlinedPrinter)
                    ->url(route('procurement.canvassing.print', $request))->openUrlInNewTab(),
                Action::make('viewRequest')->label('View request')->url(Warehousing::requestUrl($request))
                    ->visible(fn (): bool => Warehousing::canAccessScreen('procurement-requests')),
                Action::make('shareQuotes')->label('Send quotations to requester')->authorize('procurement.manage')->requiresConfirmation()
                    ->visible($request->status === WarehouseRequestStatus::Pending && $request->purchase_approval_stage === PurchaseApprovalStage::Canvassing)
                    ->action(function (Action $action) use ($request): void {
                        $this->run($action, fn () => app(PurchaseApprovalService::class)->share($request, auth()->user()), 'Quotations sent to requester');
                        $this->redirect(self::requestUrl($request));
                    }),
                Action::make('reopenQuotes')->label('Return to canvassing')->authorize('procurement.manage')
                    ->visible(in_array($request->status, [WarehouseRequestStatus::Pending, WarehouseRequestStatus::Approved], true)
                        && $request->purchaseOrder === null && $request->purchase_approval_stage !== null
                        && $request->purchase_approval_stage !== PurchaseApprovalStage::Canvassing)
                    ->schema([Textarea::make('notes')->label('Reason')->trim()->maxLength(1500)->required()])
                    ->action(function (array $data, Action $action) use ($request): void {
                        $this->run($action, fn () => app(PurchaseApprovalService::class)->returnToCanvassing($request, auth()->user(), $data['notes']), 'Returned to canvassing');
                        $this->redirect(self::requestUrl($request));
                    }),
                Procurement::createOrderAction()->record($request),
                Action::make('viewOrder')->label('View purchase order')->visible($request->purchaseOrder !== null && Procurement::canAccessScreen('purchase-orders'))
                    ->url($request->purchaseOrder === null ? null : Procurement::orderUrl($request->purchaseOrder)),
            ])->schema([
                TextEntry::make('progress')->label('Request status')->state($request->progressLabel())->badge(),
                TextEntry::make('selectedQuotation.supplier.name')->label('Selected supplier')->placeholder('—'),
                TextEntry::make('quotationSelector.name')->label('Selected by')->placeholder('—'),
                TextEntry::make('purpose')->placeholder('—')->columnSpanFull(),
            ]),
            EmbeddedTable::make(),
        ]);
    }

    public function table(Table $table): Table
    {
        if ($this->requestId === null) {
            return $table->query(WarehouseRequest::query()->where('type', WarehouseRequestType::Procurement)
                ->with(['selectedQuotation.supplier', 'purchaseOrder'])->withCount('quotations'))
                ->defaultSort('id', 'desc')->columns([
                    TextColumn::make('number')->label('Request')->state(fn (WarehouseRequest $record): string => $record->number())
                        ->url(self::requestUrl(...)),
                    TextColumn::make('purpose')->searchable()->wrap(),
                    TextColumn::make('created_at')->label('Requested on')->date()->sortable(),
                    TextColumn::make('status')->badge(),
                    TextColumn::make('quotations_count')->label('Quotations')->numeric(),
                    TextColumn::make('selectedQuotation.supplier.name')->label('Selected supplier')->placeholder('—'),
                ])->filters([SelectFilter::make('status')->options(WarehouseRequestStatus::class)])
                ->recordActions([Action::make('compare')->label('Compare quotations')->url(self::requestUrl(...))]);
        }

        $request = $this->requisition();
        $mayChange = in_array($request->status, [WarehouseRequestStatus::Pending, WarehouseRequestStatus::Approved], true)
            && $request->purchaseOrder === null && ($request->purchase_approval_stage === null
                || $request->purchase_approval_stage === PurchaseApprovalStage::Canvassing);

        return $table->query($request->quotations()->getQuery()->with(['supplier', 'lines.requisitionLine.item']))
            ->defaultSort('total')->emptyStateHeading('No supplier quotations')->columns([
                TextColumn::make('supplier.name')->label('Supplier')->searchable(),
                TextColumn::make('reference')->label('Quote reference')->searchable(),
                TextColumn::make('item_prices')->label('Item and unit price')->listWithLineBreaks()->wrap()
                    ->state(fn (ProcurementQuotation $record): array => $record->lines->sortBy('warehouse_request_line_id')
                        ->map(fn ($line): string => $line->requisitionLine->displayName().' · ₱'.number_format($line->unit_cost, 2).'/'.$line->requisitionLine->unit
                            .(filled($line->offer_details) ? ' · '.$line->offer_details : ''))->values()->all()),
                TextColumn::make('total')->money('PHP')->sortable(),
                TextColumn::make('delivery_days')->label('Lead time (days)')->numeric()->sortable()->placeholder('—'),
                TextColumn::make('quoted_on')->date()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('valid_until')->date()->placeholder('—'),
                TextColumn::make('terms')->wrap()->placeholder('—'),
                TextColumn::make('selection')->label('Status')->badge()
                    ->state(fn (ProcurementQuotation $record): string => match (true) {
                        $record->id === (int) $request->selected_quotation_id => $record->isCurrent() ? 'Selected' : 'Selected · unavailable',
                        ! $record->isCurrent() => 'Unavailable',
                        default => 'Available',
                    })->color(fn (string $state): string => match ($state) {
                        'Selected' => 'success', 'Unavailable', 'Selected · unavailable' => 'warning', default => 'gray',
                    }),
            ])->headerActions([
                Action::make('addQuotation')->label('Add quotation')->authorize('procurement.manage')->visible($mayChange)
                    ->schema(fn (): array => $this->quotationFields($request))
                    ->action(function (array $data, Action $action) use ($request): void {
                        $this->saveQuotation($request, $data, $action);
                    }),
            ])->recordActions([
                Action::make('viewAttachment')->label('View seller quotation')->icon(Heroicon::OutlinedPaperClip)
                    ->visible(fn (ProcurementQuotation $record): bool => filled($record->attachment_path))
                    ->url(QuotationAttachment::url(...))->openUrlInNewTab(),
                Action::make('editQuotation')->label('Edit')->authorize('procurement.manage')->visible($mayChange)
                    ->fillForm(fn (ProcurementQuotation $record): array => [
                        'supplier_id' => $record->supplier_id, 'reference' => $record->reference, 'quoted_on' => $record->quoted_on,
                        'valid_until' => $record->valid_until, 'delivery_days' => $record->delivery_days, 'terms' => $record->terms,
                        'unit_costs' => $record->lines->pluck('unit_cost', 'warehouse_request_line_id')->all(),
                        'offers' => $record->lines->pluck('offer_details', 'warehouse_request_line_id')->all(),
                    ])->schema(fn (): array => $this->quotationFields($request))
                    ->action(function (ProcurementQuotation $record, array $data, Action $action) use ($request): void {
                        $this->saveQuotation($request, $data, $action, $record);
                    }),
                Action::make('selectSupplier')->label('Select supplier')->authorize('procurement.manage')->requiresConfirmation()
                    ->visible(fn (ProcurementQuotation $record): bool => $mayChange && $request->purchase_approval_stage === null && $record->isCurrent() && $record->id !== (int) $request->selected_quotation_id)
                    ->modalHeading(fn (ProcurementQuotation $record): string => 'Select '.$record->supplier->name)
                    ->action(function (ProcurementQuotation $record, Action $action) use ($request): void {
                        $this->run($action, fn () => app(QuotationService::class)->select($record, auth()->user()), 'Supplier selected');
                        $this->redirect(self::requestUrl($request));
                    }),
            ]);
    }

    private function requisition(): WarehouseRequest
    {
        return WarehouseRequest::query()->where('type', WarehouseRequestType::Procurement)
            ->with(['selectedQuotation.supplier', 'quotationSelector', 'purchaseOrder'])->findOrFail($this->requestId);
    }

    private function quotationFields(WarehouseRequest $request): array
    {
        return [
            Select::make('supplier_id')->label('Supplier')->required()->searchable()
                ->options(fn (): array => Supplier::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all()),
            TextInput::make('reference')->label('Quotation reference')->required()->trim()->maxLength(100),
            DatePicker::make('quoted_on')->required()->default(today())->maxDate(today()),
            DatePicker::make('valid_until')->afterOrEqual('quoted_on'),
            TextInput::make('delivery_days')->label('Lead time (days)')->integer()->minValue(0)->maxValue(3650),
            Textarea::make('terms')->trim()->maxLength(1500),
            FileUpload::make('attachment')->label('Seller quotation file')->storeFiles(false)
                ->acceptedFileTypes(array_values(QuotationAttachment::MIME_TYPES))->maxSize(QuotationAttachment::MAX_KILOBYTES)
                ->helperText('Upload a PDF, JPG, PNG, or WebP up to 10 MB. Uploading a new file replaces the current attachment.'),
            Section::make('Requested items')->schema($request->lines()->with('item')->get()->flatMap(fn ($line): array => [
                TextInput::make('unit_costs.'.$line->id)->label($line->displayName()." · {$line->quantity} {$line->unit}")
                    ->prefix('₱')->numeric()->minValue(0.01)->maxValue(9999999999.99)->step(0.01)->required(),
                Textarea::make('offers.'.$line->id)->label('Offered brand, model, or specifications')->trim()->maxLength(1500),
            ])->all()),
        ];
    }

    private function saveQuotation(WarehouseRequest $request, array $data, Action $action, ?ProcurementQuotation $quotation = null): void
    {
        $this->run($action, fn () => app(QuotationService::class)->save($request, $data, auth()->user(), $quotation), 'Quotation saved');
        $this->redirect(self::requestUrl($request));
    }

    private function run(Action $action, \Closure $operation, string $success): void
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
