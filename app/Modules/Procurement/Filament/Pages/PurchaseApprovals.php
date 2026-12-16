<?php

namespace App\Modules\Procurement\Filament\Pages;

use App\Models\User;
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
use Illuminate\Validation\ValidationException;

class PurchaseApprovals extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|\UnitEnum|null $navigationGroup = Procurement::GROUP;

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'procurement/purchase-approvals';

    public static function canAccess(): bool
    {
        $actor = auth()->user();

        return $actor instanceof User && $actor->is_active !== false && app(PurchaseApprovalService::class)->hasApprovalAccess($actor);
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
        return $table->query(app(PurchaseApprovalService::class)->awaiting(auth()->user())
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
            ]);
    }

    private function decisionAction(bool $approve): Action
    {
        return Action::make($approve ? 'approve' : 'reject')->label($approve ? 'Approve' : 'Reject')
            ->color($approve ? 'success' : 'danger')
            ->fillForm(fn (WarehouseRequest $record): array => ['stage' => $record->purchase_approval_stage->value])
            ->modalHeading(fn (WarehouseRequest $record): string => ($approve ? 'Approve ' : 'Reject ').$record->number())
            ->schema([Hidden::make('stage')->required(), Textarea::make('notes')->label($approve ? 'Approval notes' : 'Reason')
                ->trim()->maxLength(1500)->required(! $approve)])
            ->action(function (WarehouseRequest $record, array $data, Action $action) use ($approve): void {
                $this->hydrate();
                try {
                    app(PurchaseApprovalService::class)->decide($record, auth()->user(), $approve, $data['notes'] ?? null, PurchaseApprovalStage::tryFrom($data['stage']));
                } catch (ValidationException $exception) {
                    Notification::make()->danger()->title('Decision could not be saved')->body(collect($exception->errors())->flatten()->first())->send();
                    $action->halt();
                }
                Notification::make()->success()->title($approve ? 'Purchase request approved' : 'Purchase request rejected')->send();
            });
    }
}
