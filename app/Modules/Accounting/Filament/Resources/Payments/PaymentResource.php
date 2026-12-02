<?php

namespace App\Modules\Accounting\Filament\Resources\Payments;

use App\Modules\Accounting\Enums\PaymentMethod;
use App\Modules\Accounting\Enums\PaymentStatus;
use App\Modules\Accounting\Filament\Pages\Payment as PaymentPage;
use App\Modules\Accounting\Filament\PaymentMenu;
use App\Modules\Accounting\Models\Payment;
use App\Modules\Accounting\Services\PaymentService;
use App\Modules\Accounts\Support\ChecksPageAccess;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

use function Filament\Support\original_request;

/** Official receipts: list, re-print and cancel ORs. ORs are taken on the Payment page. */
class PaymentResource extends Resource
{
    use ChecksPageAccess;

    protected static ?string $model = Payment::class;

    protected static string|UnitEnum|null $navigationGroup = 'Fees & Assessment';

    protected static ?string $navigationParentItem = PaymentMenu::LABEL;

    protected static ?int $navigationSort = PaymentMenu::SORT['reprint_or'];

    protected static ?string $navigationLabel = 'Re-print OR';

    protected static ?string $modelLabel = 'official receipt';

    protected static ?string $slug = 'official-receipts';

    protected static ?string $recordTitleAttribute = 'or_no';

    /**
     * Under Fees & Assessment > Payment, the official receipts list is opened four ways: Check Payment Mgmt and
     * Credit Card/E-Pay Mgmt (filtered by how it was paid), Cancel OR (valid receipts) and Re-print OR (all).
     */
    public static function getNavigationItems(): array
    {
        $onList = fn (): bool => original_request()->routeIs(static::getNavigationItemActiveRoutePattern());
        $filter = fn (string $name): ?string => data_get(original_request()->query('filters'), "{$name}.value");
        $listUrl = fn (array $filters): string => static::getUrl('index', ['filters' => $filters]);

        $items = parent::getNavigationItems();
        foreach ($items as $item) {
            $item->activeWhen(fn (): bool => $onList() && blank($filter('method')) && blank($filter('status')));
        }

        return [
            PaymentMenu::parent(),
            PaymentMenu::link('Check Payment Mgmt', 'check_payments', $listUrl(['method' => ['value' => PaymentMethod::Check->value]]),
                fn (): bool => $onList() && $filter('method') === PaymentMethod::Check->value),
            PaymentMenu::link('Credit Card/E-Pay Mgmt', 'card_payments', $listUrl(['method' => ['value' => PaymentMethod::Card->value]]),
                fn (): bool => $onList() && $filter('method') === PaymentMethod::Card->value),
            PaymentMenu::link('Cancel OR', 'cancel_or', $listUrl(['status' => ['value' => PaymentStatus::Valid->value]]),
                fn (): bool => $onList() && $filter('status') === PaymentStatus::Valid->value && blank($filter('method')))
                ->visible(fn (): bool => (bool) auth()->user()?->can('fees.cancel')),
            ...$items,
        ];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['student', 'receiver', 'lines']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('or_no')->label('OR no.')->searchable()->sortable()->weight('bold'),
                TextColumn::make('paid_on')->label('Date')->date('M j, Y')->sortable(),
                TextColumn::make('student.student_no')->label('Student ID')->searchable(),
                TextColumn::make('student.full_name')->label('Student')
                    ->searchable(query: fn (Builder $query, string $search) => $query->whereHas('student', fn ($q) => $q->where('last_name', 'like', "%{$search}%")->orWhere('first_name', 'like', "%{$search}%"))),
                TextColumn::make('particulars')->state(fn (Payment $record) => $record->lines->pluck('description')->all())->listWithLineBreaks()->toggleable(),
                TextColumn::make('method')->label('Paid by')->badge()
                    ->description(fn (Payment $record) => $record->check_no ? "Check {$record->check_no}, {$record->bank}" : ($record->reference_no ? "Ref. {$record->reference_no}" : null)),
                TextColumn::make('total')->money('PHP')->alignEnd()->sortable(),
                TextColumn::make('receiver.name')->label('Cashier')->toggleable(),
                TextColumn::make('status')->badge()
                    ->description(fn (Payment $record) => $record->isCancelled() ? $record->cancel_reason : null),
            ])
            ->filters([
                Filter::make('paid_on')
                    ->schema([DatePicker::make('from'), DatePicker::make('until')])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn ($q, $d) => $q->whereDate('paid_on', '>=', $d))
                        ->when($data['until'] ?? null, fn ($q, $d) => $q->whereDate('paid_on', '<=', $d))),
                SelectFilter::make('method')->label('Paid by')->options(PaymentMethod::class),
                SelectFilter::make('status')->options(PaymentStatus::class),
                SelectFilter::make('received_by')->label('Cashier')->relationship('receiver', 'name'),
            ])
            ->recordActions([
                Action::make('print')->label('Re-print OR')->icon(Heroicon::OutlinedPrinter)->color('gray')
                    ->visible(fn () => auth()->user()->can('fees.collect'))
                    ->url(fn (Payment $record) => route('fees-documents.receipt', $record), shouldOpenInNewTab: true),
                Action::make('modify')->label('Modify')->icon(Heroicon::OutlinedPencilSquare)->color('gray')
                    ->visible(fn (Payment $record) => ! $record->isCancelled() && \App\Modules\Accounting\Filament\Pages\PaymentModification::canAccess())
                    ->url(fn (Payment $record) => \App\Modules\Accounting\Filament\Pages\PaymentModification::getUrl(['or' => $record->or_no])),
                Action::make('cancel')->label('Cancel OR')->icon(Heroicon::OutlinedXCircle)->color('danger')
                    ->visible(fn (Payment $record) => ! $record->isCancelled() && auth()->user()->can('fees.cancel'))
                    ->requiresConfirmation()
                    ->modalHeading(fn (Payment $record) => "Cancel OR {$record->or_no}?")
                    ->modalDescription('The OR keeps its number but no longer counts as paid. This is logged.')
                    ->schema([Textarea::make('reason')->label('Reason')->required()->maxLength(255)])
                    ->action(function (Payment $record, array $data) {
                        app(PaymentService::class)->cancel($record, $data['reason']);
                        Notification::make()->success()->title("OR {$record->or_no} cancelled")->send();
                    }),
            ])
            ->emptyStateHeading('No official receipts yet');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManagePayments::route('/')];
    }
}
