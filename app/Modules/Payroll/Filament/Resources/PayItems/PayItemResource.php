<?php

namespace App\Modules\Payroll\Filament\Resources\PayItems;

use App\Modules\Accounts\Support\ChecksPageAccess;
use App\Modules\HR\Models\Employee;
use App\Modules\Payroll\Models\LoanPayment;
use App\Modules\Payroll\Models\PayItem;
use App\Modules\Payroll\Models\PayItemSkip;
use App\Modules\Payroll\Services\LoanCapService;
use App\Modules\Payroll\Services\PayrollService;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/** Payroll > Pay Items: recurring allowances and deductions per employee (payroll.manage to change). */
class PayItemResource extends Resource
{
    use ChecksPageAccess;

    protected static ?string $model = PayItem::class;

    protected static string|UnitEnum|null $navigationGroup = 'Payroll';

    protected static ?int $navigationSort = 20;

    protected static ?string $navigationLabel = 'Pay Items';

    protected static ?string $modelLabel = 'pay item';

    protected static ?string $slug = 'payroll/pay-items';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    public static function canViewAny(): bool
    {
        return (bool) auth()->user()?->can('payroll.view');
    }

    public static function canCreate(): bool
    {
        return (bool) auth()->user()?->can('payroll.manage');
    }

    public static function canEdit(Model $record): bool
    {
        return self::canCreate();
    }

    public static function canDelete(Model $record): bool
    {
        return self::canCreate();
    }

    public static function canRestore(Model $record): bool
    {
        return self::canCreate();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('employee_id')->label('Employee')->required()->searchable()->columnSpanFull()
                ->options(fn () => Employee::query()->orderBy('last_name')->orderBy('first_name')->get()
                    ->mapWithKeys(fn (Employee $e) => [$e->id => "{$e->employee_no} · {$e->full_name}"])->all()),
            Select::make('kind')->options(PayItem::KINDS)->required()->default('earning')->live(),
            TextInput::make('name')->required()->maxLength(150)->placeholder('Rice allowance, SSS loan, Computer loan'),
            TextInput::make('loan_amount')->label('Loan amount')->numeric()->minValue(0.01)->prefix('₱')
                ->visible(fn (Get $get) => $get('kind') === 'deduction')
                ->helperText('For a loan: deducted every cut-off it applies to until paid; the last deduction is the balance. Leave blank if not a loan.')
                ->live(onBlur: true)->afterStateUpdated(fn (Get $get, Set $set) => self::fillInstallment($get, $set)),
            TextInput::make('term_months')->label('Pay in (months)')->integer()->minValue(1)->maxValue(600)->dehydrated(false)
                ->visible(fn (Get $get) => $get('kind') === 'deduction' && filled($get('loan_amount')))
                ->helperText('e.g. 36 for 3 years. Fills in the amount per cut-off.')
                ->live(onBlur: true)->afterStateUpdated(fn (Get $get, Set $set) => self::fillInstallment($get, $set)),
            TextInput::make('amount')->label('Amount per cut-off')->required()->numeric()->minValue(0.01)->prefix('₱')
                ->rule(fn (Get $get, ?PayItem $record) => self::loanCapRule($get, $record)),
            Select::make('cutoff')->label(fn (Get $get) => $get('kind') === 'deduction' ? 'Deducted on' : 'Paid on')
                ->options(PayItem::CUTOFFS)->required()->default('both')
                ->live()->afterStateUpdated(fn (Get $get, Set $set) => self::fillInstallment($get, $set)),
            Toggle::make('taxable')->default(true)->visible(fn (Get $get) => $get('kind') === 'earning')
                ->helperText('Off for non-taxable (de minimis) allowances.'),
            DatePicker::make('starts_on')->label(fn (Get $get) => $get('kind') === 'deduction' ? 'Start deducting from' : 'From'),
            DatePicker::make('ends_on')->label('Until')->afterOrEqual('starts_on'),
            Toggle::make('paused')->label('Paused')->columnSpanFull()
                ->helperText('Not paid or deducted while paused; turn it off to go on in the next payroll.'),
            TextInput::make('remarks')->maxLength(255)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['employee', 'skips', 'payments']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('employee.full_name')->label('Employee')
                    ->searchable(query: fn (Builder $query, string $search) => $query->whereHas('employee', fn ($e) => $e->where('last_name', 'like', "%{$search}%")
                        ->orWhere('first_name', 'like', "%{$search}%")->orWhere('employee_no', 'like', "%{$search}%"))),
                TextColumn::make('kind')->formatStateUsing(fn (string $state) => PayItem::KINDS[$state] ?? $state)->badge()
                    ->color(fn (string $state) => $state === 'earning' ? 'success' : 'warning'),
                TextColumn::make('name')->searchable(),
                TextColumn::make('amount')->label('Per cut-off')->money('PHP')->alignEnd(),
                TextColumn::make('loan_amount')->label('Loan')->money('PHP')->alignEnd()->placeholder('-'),
                TextColumn::make('loan_balance')->label('Balance')->alignEnd()->placeholder('-')
                    ->state(fn (PayItem $record) => $record->balance())
                    ->formatStateUsing(fn ($state) => $state === null ? null : '₱'.number_format((float) $state, 2)),
                TextColumn::make('cutoff')->label('Cut-off')->formatStateUsing(fn (string $state) => PayItem::CUTOFFS[$state] ?? $state),
                TextColumn::make('item_status')->label('Status')->badge()
                    ->state(fn (PayItem $record) => match (true) {
                        $record->isLoan() && $record->balance() <= 0 => 'Paid',
                        $record->paused => 'Paused',
                        default => 'Active',
                    })
                    ->color(fn (string $state) => match ($state) {
                        'Paid' => 'success',
                        'Paused' => 'gray',
                        default => 'info',
                    })
                    ->description(fn (PayItem $record) => $record->skips->isEmpty() ? null
                        : 'Skipped: '.$record->skips->sortBy(fn (PayItemSkip $s) => sprintf('%04d%02d%d', $s->period_year, $s->period_month, $s->cutoff))
                            ->map(fn (PayItemSkip $s) => $s->label())->implode('; ')),
                IconColumn::make('taxable')->boolean(),
                TextColumn::make('starts_on')->label('From')->date('M j, Y')->placeholder('-'),
                TextColumn::make('ends_on')->label('Until')->date('M j, Y')->placeholder('-'),
            ])
            ->filters([SelectFilter::make('kind')->options(PayItem::KINDS), TrashedFilter::make()])
            ->recordActions([self::payLoanAction(), self::cancelPaymentAction(), self::skipAction(), self::pauseAction(), EditAction::make(), DeleteAction::make(), RestoreAction::make()])
            ->emptyStateHeading('No pay items')
            ->emptyStateDescription('Add recurring allowances (e.g. rice, transportation) and deductions (e.g. SSS or Pag-IBIG loans).');
    }

    /** Skip the item in one cut-off (or deduct it there again); it goes on in the cut-offs after. */
    public static function skipAction(): Action
    {
        return Action::make('skip')->label('Skip a cut-off')->icon(Heroicon::OutlinedForward)->color('gray')
            ->visible(fn (PayItem $record) => self::canEdit($record) && ! $record->trashed())
            ->modalDescription('The item is left out of the payroll of that cut-off only and goes on in the next one. Choose a skipped cut-off to deduct it there again.')
            ->schema([
                Select::make('period')->label('Cut-off')->required()->options(fn (PayItem $record) => $record->upcomingCutoffs()),
                TextInput::make('reason')->maxLength(255),
            ])
            ->action(function (PayItem $record, array $data): void {
                [$year, $month, $cutoff] = array_map('intval', explode('-', $data['period']));
                $skipped = app(PayrollService::class)->toggleSkip($record, $year, $month, $cutoff, $data['reason'] ?? null);
                Notification::make()->success()->title(($skipped ? 'Skipped in ' : 'Deducted again in ').PayItem::cutoffLabel($year, $month, $cutoff))->send();
            });
    }

    /** Pay a loan in advance or in full: outside payroll (cash / bank) or through payroll in a chosen cut-off. */
    public static function payLoanAction(): Action
    {
        return Action::make('payLoan')->label('Pay loan')->icon(Heroicon::OutlinedBanknotes)->color('success')
            ->visible(fn (PayItem $record) => self::canEdit($record) && ! $record->trashed() && $record->isLoan() && $record->balance() > 0)
            ->modalHeading(fn (PayItem $record) => "Pay {$record->name}: {$record->employee?->full_name}")
            ->modalDescription(fn (PayItem $record) => 'Balance after posted payroll: ₱'.number_format((float) $record->balance(), 2)
                .'. After an advance payment the usual ₱'.number_format((float) $record->amount, 2).' per cut-off goes on, so the loan ends sooner.')
            ->schema([
                Select::make('method')->label('Paid')->options(LoanPayment::METHODS)->required()->default('cash')->live(),
                Toggle::make('full_balance')->label('Pay the full balance')->live(),
                TextInput::make('amount')->label('Amount')->numeric()->minValue(0.01)->prefix('₱')
                    ->required(fn (Get $get) => ! $get('full_balance'))->visible(fn (Get $get) => ! $get('full_balance')),
                DatePicker::make('paid_on')->label('Date paid')->default(today())
                    ->required(fn (Get $get) => $get('method') === 'cash')->visible(fn (Get $get) => $get('method') === 'cash'),
                TextInput::make('reference')->label('OR / reference no.')->maxLength(100)->visible(fn (Get $get) => $get('method') === 'cash'),
                Select::make('period')->label('Deduct in cut-off')->options(fn (PayItem $record) => $record->upcomingCutoffs(12, true))
                    ->required(fn (Get $get) => $get('method') === 'payroll')->visible(fn (Get $get) => $get('method') === 'payroll')
                    ->helperText('Deducted there instead of the usual amount, even if the loan is paused or skipped then.'),
                TextInput::make('remarks')->maxLength(255),
            ])
            ->action(function (PayItem $record, array $data, Action $action): void {
                try {
                    $payment = app(PayrollService::class)->payLoan($record, $data);
                    Notification::make()->success()->title('Payment recorded')->body($payment->label())->send();
                } catch (ValidationException $e) {
                    Notification::make()->danger()->title('Not saved')->body(collect($e->errors())->flatten()->first())->send();
                    $action->halt();
                }
            });
    }

    /** Cancel a loan payment (one through payroll only while its cut-off is not posted). */
    public static function cancelPaymentAction(): Action
    {
        return Action::make('cancelPayment')->label('Cancel a payment')->icon(Heroicon::OutlinedXCircle)->color('gray')
            ->visible(fn (PayItem $record) => self::canEdit($record) && $record->isLoan() && $record->payments->isNotEmpty())
            ->schema([
                Select::make('payment_id')->label('Payment')->required()
                    ->options(fn (PayItem $record) => $record->payments->sortByDesc('id')
                        ->mapWithKeys(fn (LoanPayment $p) => [$p->id => $p->label().($p->isCash() ? ': ₱'.number_format((float) $p->amount, 2) : '')])->all()),
            ])
            ->action(function (PayItem $record, array $data, Action $action): void {
                try {
                    app(PayrollService::class)->cancelLoanPayment($record->payments()->findOrFail($data['payment_id']));
                    Notification::make()->success()->title('Payment cancelled')->send();
                } catch (ValidationException $e) {
                    Notification::make()->danger()->title('Not cancelled')->body(collect($e->errors())->flatten()->first())->send();
                    $action->halt();
                }
            });
    }

    /** Pause the item until it is turned back on. */
    public static function pauseAction(): Action
    {
        return Action::make('pause')
            ->label(fn (PayItem $record) => $record->paused ? 'Resume' : 'Pause')
            ->icon(fn (PayItem $record) => $record->paused ? Heroicon::OutlinedPlay : Heroicon::OutlinedPause)->color('gray')
            ->visible(fn (PayItem $record) => self::canEdit($record) && ! $record->trashed())
            ->requiresConfirmation()
            ->modalDescription(fn (PayItem $record) => $record->paused ? 'It is paid or deducted again from the next payroll generated or recomputed.'
                : 'It is left out of every payroll generated or recomputed until you resume it.')
            ->action(function (PayItem $record): void {
                $record->update(['paused' => ! $record->paused]);
                Notification::make()->success()->title($record->paused ? 'Paused' : 'Resumed')->send();
            });
    }

    /** Payroll Setup > Loan cap: a new or bigger loan must leave the employee enough net pay. */
    private static function loanCapRule(Get $get, ?PayItem $record): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($get, $record): void {
            try {
                app(LoanCapService::class)->check([
                    'employee_id' => $get('employee_id') ?? $record?->employee_id, 'kind' => $get('kind') ?? $record?->kind,
                    'loan_amount' => $get('loan_amount'), 'amount' => $value, 'cutoff' => $get('cutoff') ?? 'both',
                ], $record);
            } catch (ValidationException $e) {
                $fail(collect($e->errors())->flatten()->first());
            }
        };
    }

    private static function fillInstallment(Get $get, Set $set): void
    {
        $loan = (float) $get('loan_amount');
        $months = (int) $get('term_months');
        if ($loan > 0 && $months > 0) {
            $set('amount', number_format(PayItem::installment($loan, $months, (string) ($get('cutoff') ?: 'both')), 2, '.', ''));
        }
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManagePayItems::route('/')];
    }
}
