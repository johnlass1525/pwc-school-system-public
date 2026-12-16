<?php

namespace App\Modules\Payroll\Filament\Pages;

use App\Models\User;
use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Payroll\Enums\WarehouseRequestStatus;
use App\Modules\Payroll\Enums\WarehouseRequestType;
use App\Modules\Payroll\Filament\WarehouseRequestForm;
use App\Modules\Payroll\Models\WarehouseRequest;
use App\Modules\Payroll\Models\WarehouseRequestLine;
use App\Modules\Payroll\Services\WarehouseService;
use App\Modules\Procurement\Enums\PurchaseApprovalStage;
use App\Modules\Procurement\Models\ProcurementQuotation;
use App\Modules\Procurement\Services\PurchaseApprovalService;
use App\Modules\Procurement\Support\QuotationAttachment;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class MySupplyRequests extends Page implements HasTable
{
    use InteractsWithTable;

    public const PERMISSION = 'warehouse.my-supply-requests';

    protected static ?string $navigationLabel = 'My Supply Requests';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static ?int $navigationSort = 25;

    #[Locked]
    public ?int $requestId = null;

    public static function canAccess(): bool
    {
        $actor = auth()->user();

        return $actor instanceof User && $actor->can('warehouse.self_request') && PageAccess::allowsPage(self::PERMISSION, $actor)
            && app(WarehouseService::class)->departmentFor($actor) !== null;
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

        $request = $this->ownedRequests()->with([
            'department', 'submitter', 'reviewer', 'completer', 'canceller', 'lines.item', 'lines.movement',
            'requester.employee.supervisor.user', 'approvalEvents.actor', 'quotations.supplier', 'quotations.lines.requisitionLine.item',
            'departmentRequest', 'replenishments' => fn ($rows) => $rows->with('purchaseOrder')->withCount('quotations'),
            'purchaseOrder.lines', 'purchaseOrder.deliveries',
        ])->findOrFail($this->requestId);

        return $schema->record($request)->components([
            Section::make($request->number())->key('employeeSupplyRequest')->headerActions([
                Action::make('allMyRequests')->label('All my requests')->url(self::getUrl()),
                ...$this->quotationActions($request),
            ])->columns(3)->schema([
                TextEntry::make('type'),
                TextEntry::make('progress')->label('Status')->state($request->progressLabel())->badge(),
                TextEntry::make('unit_head')->label('Unit head')
                    ->state($request->requester?->employee?->supervisor?->user?->name)->placeholder('HR has not linked a supervisor account')
                    ->visible($request->purchase_approval_stage === PurchaseApprovalStage::UnitHead),
                TextEntry::make('department.name')->label('Department'),
                TextEntry::make('created_at')->label('Submitted on')->dateTime(),
                TextEntry::make('submitter.name')->label('Submitted on your behalf by')
                    ->visible($request->wasFiledOnBehalf()),
                TextEntry::make('purpose')->placeholder('—')->columnSpanFull(),
                TextEntry::make('warehouse_request')->label('Linked warehouse request')->state($request->departmentRequest?->number())
                    ->visible($request->departmentRequest !== null)
                    ->url(fn (): ?string => (int) $request->departmentRequest?->requested_by === (int) $request->requested_by
                        ? self::getUrl(['request' => $request->department_request_id]) : null),
            ]),
            RepeatableEntry::make('lines')->label('Requested items')->columns(3)->schema([
                TextEntry::make('item_name')->label('Item')->state(fn (WarehouseRequestLine $record): string => $record->displayName()),
                TextEntry::make('specifications')->placeholder('—')->visible($request->purchase_approval_stage !== null),
                TextEntry::make('quantity')->label('Requested')->formatStateUsing(fn (int $state, WarehouseRequestLine $record): string => "{$state} {$record->unit}"),
                TextEntry::make('reserved_quantity')->label('Reserved')->numeric()->visible($request->type === WarehouseRequestType::Department),
                TextEntry::make('movement.quantity')->label('Issued')->numeric()->visible($request->type === WarehouseRequestType::Department),
            ]),
            RepeatableEntry::make('quotations')->label('Supplier quotations')->extraAttributes(['id' => 'supplier-quotations'])->columns(4)
                ->visible($request->hasSharedQuotations())->schema([
                    TextEntry::make('supplier.name')->label('Supplier'),
                    TextEntry::make('reference'),
                    TextEntry::make('total')->money('PHP'),
                    TextEntry::make('delivery_days')->label('Lead time (days)')->placeholder('—'),
                    TextEntry::make('valid_until')->date()->placeholder('—'),
                    TextEntry::make('terms')->placeholder('—'),
                    View::make('procurement::requester-quotation-document')->columnSpanFull()
                        ->viewData(fn (ProcurementQuotation $record): array => [
                            'quotation' => $record,
                            'url' => QuotationAttachment::url($record, absolute: false),
                            'isPdf' => pathinfo($record->attachment_path ?? '', PATHINFO_EXTENSION) === 'pdf',
                        ]),
                    TextEntry::make('selection')->label('Status')->badge()->state(fn (ProcurementQuotation $record): string => match (true) {
                        $record->id === (int) $request->selected_quotation_id => 'Confirmed',
                        $record->isCurrent() => 'Available',
                        default => 'Unavailable',
                    }),
                    RepeatableEntry::make('lines')->label('Quoted items')->columns(3)->columnSpanFull()->schema([
                        TextEntry::make('item')->state(fn ($record): string => $record->requisitionLine->displayName()),
                        TextEntry::make('offer_details')->label('Offered model or specifications')->placeholder('—')->columnSpanFull(),
                        TextEntry::make('unit_cost')->money('PHP'),
                        TextEntry::make('total')->money('PHP'),
                    ]),
                ]),
            RepeatableEntry::make('approvalEvents')->label('Purchase approval history')->columns(4)
                ->visible($request->approvalEvents->isNotEmpty())->schema([
                    TextEntry::make('stage')->label('Step'),
                    TextEntry::make('decision'),
                    TextEntry::make('actor.name')->label('By')->placeholder('—'),
                    TextEntry::make('created_at')->label('Time')->dateTime(),
                    TextEntry::make('notes')->placeholder('—')->columnSpanFull(),
                ]),
            Section::make('Request history')->columns(2)->schema([
                TextEntry::make('reviewer.name')->label('Reviewed by')->placeholder('—'),
                TextEntry::make('reviewed_at')->label('Reviewed on')->dateTime()->placeholder('—'),
                TextEntry::make('review_notes')->placeholder('—')->columnSpanFull(),
                TextEntry::make('completer.name')->label('Issued / received by')->placeholder('—'),
                TextEntry::make('completed_at')->label('Issued / received on')->dateTime()->placeholder('—'),
                TextEntry::make('completion_reference')->label('Reference')->placeholder('—'),
                TextEntry::make('canceller.name')->label('Cancelled by')->visible($request->cancelled_at !== null),
                TextEntry::make('cancelled_at')->visible($request->cancelled_at !== null)->dateTime(),
            ]),
            Section::make('Purchase and delivery')->columns(3)->visible($request->purchaseOrder !== null)->schema([
                TextEntry::make('purchase_order')->label('Purchase order')->state($request->purchaseOrder?->number()),
                TextEntry::make('purchaseOrder.ordered_on')->label('Ordered on')->date(),
                TextEntry::make('purchaseOrder.expected_on')->label('Expected delivery')->date()->placeholder('—'),
                RepeatableEntry::make('purchaseOrder.lines')->label('Order quantities')->columns(3)->columnSpanFull()->schema([
                    TextEntry::make('item_name')->label('Item'),
                    TextEntry::make('quantity')->label('Ordered')->numeric(),
                    TextEntry::make('received_quantity')->label('Received')->numeric(),
                ]),
                RepeatableEntry::make('purchaseOrder.deliveries')->label('Delivery receipts')->columns(2)->columnSpanFull()->schema([
                    TextEntry::make('reference'),
                    TextEntry::make('delivered_on')->date(),
                ]),
            ]),
            RepeatableEntry::make('replenishments')->label('Related purchase requests')->columns(3)
                ->visible($request->replenishments->isNotEmpty())->schema([
                    TextEntry::make('number')->label('Purchase request')->state(fn (WarehouseRequest $record): string => $record->number())
                        ->url(fn (WarehouseRequest $record): ?string => (int) $record->requested_by === (int) $request->requested_by
                            ? self::getUrl(['request' => $record->id]) : null),
                    TextEntry::make('progress')->label('Status')->state(fn (WarehouseRequest $record): string => $record->progressLabel())->badge(),
                    TextEntry::make('purchaseOrder.expected_on')->label('Expected delivery')->date()->placeholder('—'),
                ]),
            EmbeddedTable::make(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table->query($this->ownedRequests()->with(['department', 'purchaseOrder', 'replenishments', 'submitter'])->withCount('quotations')
            ->when($this->requestId !== null, fn (Builder $rows): Builder => $rows->whereKey($this->requestId)))
            ->defaultSort('id', 'desc')->columns([
                TextColumn::make('number')->label('Request')->state(fn (WarehouseRequest $record): string => $record->number())
                    ->url(fn (WarehouseRequest $record): string => self::getUrl(['request' => $record->id])),
                TextColumn::make('type')->badge(),
                TextColumn::make('purpose')->searchable()->wrap()->placeholder('—'),
                TextColumn::make('filed_by')->label('Filed by')
                    ->state(fn (WarehouseRequest $record): ?string => $record->wasFiledOnBehalf() ? $record->submitter?->name : null)->placeholder('—'),
                TextColumn::make('department.name')->label('Department'),
                TextColumn::make('progress')->label('Status')->state(fn (WarehouseRequest $record): string => $record->progressLabel())->badge(),
                TextColumn::make('created_at')->label('Submitted on')->dateTime()->sortable(),
            ])->filters([
                SelectFilter::make('type')->options(WarehouseRequestType::class),
                SelectFilter::make('status')->options(WarehouseRequestStatus::class),
            ])->headerActions([
                $this->submitAction(WarehouseRequestType::Department, 'requestStock', 'Request warehouse stock'),
                $this->submitAction(WarehouseRequestType::Procurement, 'requestPurchase', 'Request a purchase'),
            ])->recordActions([
                Action::make('viewQuotations')->label('View quotations')->icon(Heroicon::OutlinedPaperClip)
                    ->visible(fn (WarehouseRequest $record): bool => $this->requestId === null && $record->hasSharedQuotations())
                    ->url(fn (WarehouseRequest $record): string => self::getUrl(['request' => $record->id]).'#supplier-quotations'),
                Action::make('withdraw')->label('Withdraw')->requiresConfirmation()->color('gray')
                    ->visible(fn (WarehouseRequest $record): bool => $record->status === WarehouseRequestStatus::Pending
                        && app(WarehouseService::class)->canCancel($record, auth()->user()))
                    ->action(function (WarehouseRequest $record, Action $action): void {
                        $this->run($action, fn () => app(WarehouseService::class)->cancel($record, auth()->user()), 'Request withdrawn');
                    }),
            ]);
    }

    private function ownedRequests(): Builder
    {
        return WarehouseRequest::query()->where('requested_by', auth()->id());
    }

    private function submitAction(WarehouseRequestType $type, string $actionName, string $label): Action
    {
        return Action::make($actionName)->label($label)->visible($this->requestId === null)
            ->schema(WarehouseRequestForm::fields(allowNewItems: $type === WarehouseRequestType::Procurement))
            ->action(function (array $data, Action $action) use ($type): void {
                $this->run($action, fn () => app(WarehouseService::class)->submit($type, $data, auth()->user(), selfService: true), 'Request submitted');
            });
    }

    private function quotationActions(WarehouseRequest $request): array
    {
        if ($request->status !== WarehouseRequestStatus::Pending || $request->purchase_approval_stage !== PurchaseApprovalStage::Requester) {
            return [];
        }

        return [
            Action::make('confirmQuotation')->label('Confirm supplier quotation')
                ->schema([
                    Select::make('quotation_id')->label('Quotation')->required()->options(fn (): array => $request->quotations
                        ->filter(fn (ProcurementQuotation $quote): bool => $quote->isCurrent())
                        ->mapWithKeys(fn (ProcurementQuotation $quote): array => [
                            $quote->id => $quote->supplier->name.' · '.$quote->reference.' · ₱'.number_format($quote->total, 2),
                        ])->all()),
                ])->action(function (array $data, Action $action) use ($request): void {
                    $this->run($action, fn () => app(PurchaseApprovalService::class)->confirm($request, auth()->user(), (int) $data['quotation_id']), 'Quotation confirmed');
                    $this->redirect(self::getUrl(['request' => $request->id]));
                }),
            Action::make('requestQuoteRevision')->label('Request revised quotations')->color('gray')
                ->schema([Textarea::make('notes')->label('Reason')->trim()->maxLength(1500)->required()])
                ->action(function (array $data, Action $action) use ($request): void {
                    $this->run($action, fn () => app(PurchaseApprovalService::class)->returnToCanvassing($request, auth()->user(), $data['notes']), 'Sent back to Procurement');
                    $this->redirect(self::getUrl(['request' => $request->id]));
                }),
        ];
    }

    private function run(Action $action, \Closure $operation, string $message): void
    {
        $this->hydrate();
        try {
            $operation();
        } catch (ValidationException $exception) {
            Notification::make()->danger()->title('Request could not be saved')->body(collect($exception->errors())->flatten()->first())->send();
            $action->halt();
        }

        Notification::make()->success()->title($message)->send();
    }
}
