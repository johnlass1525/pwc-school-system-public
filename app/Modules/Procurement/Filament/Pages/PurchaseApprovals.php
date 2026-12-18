<?php

namespace App\Modules\Procurement\Filament\Pages;

use App\Models\User;
use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Payroll\Models\WarehouseRequest;
use App\Modules\Payroll\Models\WarehouseRequestLine;
use App\Modules\Procurement\Enums\PurchaseApprovalStage;
use App\Modules\Procurement\Services\PurchaseApprovalService;
use App\Modules\Procurement\Support\QuotationAttachment;
use Filament\Actions\Action;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PurchaseApprovals extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|\UnitEnum|null $navigationGroup = Procurement::GROUP;

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'procurement/purchase-approvals';

    /** Page key on User accounts; the page also needs an approval permission (accounting or procurement). */
    public const PERMISSION = 'procurement.purchase_approvals';

    public static function canAccess(): bool
    {
        $actor = auth()->user();

        if (! $actor instanceof User || $actor->is_active === false) {
            return false;
        }
        $approvals = app(PurchaseApprovalService::class);

        // Unit heads always see their team's requests; accounting / procurement approvers need the page ticked too.
        return $approvals->isUnitHead($actor) || ($approvals->approvesByPermission($actor) && PageAccess::allowsPage(self::PERMISSION, $actor));
    }

    public function hydrate(): void
    {
        abort_unless(self::canAccess(), 403);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table->query(app(PurchaseApprovalService::class)->awaiting(auth()->user(), includeOverrides: true)
            ->with(['department', 'requester', 'lines.item', 'selectedQuotation.supplier', 'selectedQuotation.lines.requisitionLine.item']))
            ->defaultSort('id')->emptyStateHeading('No purchase requests awaiting your approval')
            ->columns([
                TextColumn::make('number')->label('Request')->state(fn (WarehouseRequest $record): string => $record->number()),
                TextColumn::make('requester.name')->label('Requested by'),
                TextColumn::make('department.name')->label('Department'),
                TextColumn::make('purpose')->wrap()->placeholder('—'),
                TextColumn::make('items')->label('Requested items')->listWithLineBreaks()->wrap()
                    ->state(fn (WarehouseRequest $record): array => $record->lines->map(fn (WarehouseRequestLine $line): string => "{$line->quantity} {$line->unit} · ".$line->displayName().(filled($line->specifications) ? ' · '.$line->specifications : ''))->all()),
                TextColumn::make('selectedQuotation.supplier.name')->label('Supplier'),
                TextColumn::make('selectedQuotation.reference')->label('Quotation'),
                TextColumn::make('offered_items')->label('Offered models or specifications')->listWithLineBreaks()->wrap()
                    ->state(fn (WarehouseRequest $record): array => $record->selectedQuotation?->lines
                        ->filter(fn ($line): bool => filled($line->offer_details))
                        ->map(fn ($line): string => $line->requisitionLine->displayName().' · '.$line->offer_details)->values()->all() ?? []),
                TextColumn::make('selectedQuotation.total')->label('Quoted total')->money('PHP'),
                TextColumn::make('selectedQuotation.delivery_days')->label('Lead time (days)')->placeholder('—'),
                TextColumn::make('selectedQuotation.terms')->label('Terms')->wrap()->placeholder('—'),
                TextColumn::make('purchase_approval_stage')->label('Approval step')->badge(),
            ])->recordActions([
                Action::make('viewAttachment')->label('View seller quotation')
                    ->visible(fn (WarehouseRequest $record): bool => filled($record->selectedQuotation?->attachment_path))
                    ->url(fn (WarehouseRequest $record): ?string => $record->selectedQuotation === null ? null : QuotationAttachment::url($record->selectedQuotation))
                    ->openUrlInNewTab(),
                $this->decisionAction(true),
                $this->decisionAction(false),
                $this->decisionAction(true, override: true),
            ]);
    }

    private function decisionAction(bool $approve, bool $override = false): Action
    {
        $approvals = app(PurchaseApprovalService::class);
        $label = $override ? 'Override approvals' : ($approve ? 'Approve' : 'Reject');
        $notification = $override ? 'Purchase request approved by override' : ($approve ? 'Purchase request approved' : 'Purchase request rejected');

        return Action::make($override ? 'overrideApprovals' : ($approve ? 'approve' : 'reject'))->label($label)
            ->color($override ? 'warning' : ($approve ? 'success' : 'danger'))
            ->visible(fn (WarehouseRequest $record): bool => $override
                ? $approvals->canOverride($record, auth()->user())
                : $approvals->canDecide($record, auth()->user()))
            ->fillForm(fn (WarehouseRequest $record): array => ['stage' => $record->purchase_approval_stage->value])
            ->modalHeading(fn (WarehouseRequest $record): string => $label.' for '.$record->number())
            ->modalDescription($override ? fn (WarehouseRequest $record): string => $record->purchase_approval_stage === PurchaseApprovalStage::UnitHead
                ? 'Approve this request through Procurement and skip the remaining Unit Head and Accounting approvals.'
                : 'Approve this request through Procurement and skip the remaining Accounting approval.' : null)
            ->schema([Hidden::make('stage')->required()->rule(Rule::enum(PurchaseApprovalStage::class)),
                Textarea::make('notes')->label($override ? 'Override notes' : ($approve ? 'Approval notes' : 'Reason'))
                    ->trim()->maxLength(1500)->required(! $approve)])
            ->action(function (WarehouseRequest $record, array $data, Action $action) use ($approvals, $approve, $override, $notification): void {
                $this->hydrate();
                $actor = auth()->user();
                $stage = PurchaseApprovalStage::from($data['stage']);
                $notes = $data['notes'] ?? null;
                try {
                    if ($override) {
                        $approvals->override($record, $actor, $notes, $stage);
                    } else {
                        $approvals->decide($record, $actor, $approve, $notes, $stage);
                    }
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title('Decision could not be saved')->body(collect($exception->errors())->flatten()->first())->send();
                    $action->halt();
                }
                Notification::make()->success()->title($notification)->send();
            });
    }
}
