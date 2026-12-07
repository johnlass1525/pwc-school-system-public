<?php

namespace App\Modules\Accounting\Filament\Pages;

use App\Modules\Accounting\Filament\Pages\Concerns\TakesOfficialReceipt;
use App\Modules\Accounting\Filament\PaymentMenu;
use App\Modules\Accounting\Services\InstallmentService;
use App\Modules\Accounting\Services\PaymentService;
use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Registrar\Models\Enrollment;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * Payment > Installment Fees (old system's "Installment Fees"): pay the remaining balance of an assessed term.
 * Shows each term's installment schedule (paid, remaining, due), suggests the amount due now, and issues the OR.
 */
class InstallmentFees extends Page
{
    use TakesOfficialReceipt;

    protected static string|UnitEnum|null $navigationGroup = PaymentMenu::GROUP;

    protected static ?string $navigationParentItem = PaymentMenu::LABEL;

    protected static ?int $navigationSort = PaymentMenu::SORT['installment_fees'];

    protected static ?string $navigationLabel = 'Installment Fees';

    protected static ?string $title = 'Installment fees';

    protected static ?string $slug = 'installment-fees';

    /** @var array<string, mixed> */
    public ?array $data = [];

    /** Listed under Fees & Assessment > Payment. */
    public static function getNavigationItems(): array
    {
        return [PaymentMenu::parent(), ...parent::getNavigationItems()];
    }

    /** Same access as the cashier's Assessed Fees (Enrollment) page. */
    public static function canAccess(): bool
    {
        return PageAccess::allows(Payment::class) && (bool) auth()->user()?->can('fees.collect');
    }

    public function mount(): void
    {
        $this->data = ['student_id' => request()->integer('student') ?: null];
        $this->form->fill([...$this->data, ...$this->blankReceipt()]);
        $this->pickAccount(null);
    }

    /** @return Collection<int, array<string, mixed>> */
    public function openAccounts(): Collection
    {
        $student = $this->student();

        return $student ? ($this->memo["open:{$student->id}"] ??= app(InstallmentService::class)->openAccounts($student)) : collect();
    }

    /** @return array<string, mixed>|null */
    private function chosen(): ?array
    {
        return $this->openAccounts()->first(fn ($o) => $o['account']['enrollment']->id === (int) ($this->data['enrollment_id'] ?? 0));
    }

    /** Choose the term to pay (default: oldest with a balance) and suggest the amount due now. */
    private function pickAccount(?int $enrollmentId): void
    {
        $this->data['enrollment_id'] = $enrollmentId ?? $this->openAccounts()->first()['account']['enrollment']->id ?? null;
        $due = $this->chosen()['due_now'] ?? null;
        $this->data['amount'] = $due ? number_format($due, 2, '.', '') : null;
    }

    public function form(Schema $schema): Schema
    {
        $peso = fn ($v) => '₱'.number_format((float) $v, 2);

        return $schema->statePath('data')->columns(['default' => 1, 'md' => 2])->components([
            $this->studentField(fn () => $this->pickAccount(null)),

            Section::make('Installments')
                ->columnSpanFull()
                ->visible(fn () => $this->student() !== null)
                ->schema([View::make('accounting::installment-schedule')->viewData(fn () => ['open' => $this->openAccounts()])]),

            Section::make('Payment')
                ->columnSpanFull()
                ->visible(fn () => $this->openAccounts()->isNotEmpty())
                ->columns(['default' => 1, 'md' => 3])
                ->schema([
                    Select::make('enrollment_id')
                        ->label('Term to pay')
                        ->options(fn () => $this->openAccounts()->mapWithKeys(fn ($o) => [
                            $o['account']['enrollment']->id => "{$o['account']['enrollment']->term->name} · balance {$peso($o['account']['balance'])}",
                        ])->all())
                        ->required()
                        ->live()
                        ->afterStateUpdated(fn ($state) => $this->pickAccount($state ? (int) $state : null)),
                    TextInput::make('amount')
                        ->label('Amount paid')
                        ->numeric()->required()->minValue(0.01)->step(0.01)->prefix('₱')
                        ->helperText(fn () => ($c = $this->chosen())
                            ? "Due now {$peso($c['due_now'])}; remaining balance {$peso($c['account']['balance'])}."
                            : null),
                    ...$this->receiptFields(),
                    TextInput::make('remarks')->maxLength(255)->columnSpanFull(),
                ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('pay')
                ->footer([
                    Actions::make([
                        Action::make('pay')->label('Save payment')->icon(Heroicon::OutlinedCheckCircle)->submit('pay')
                            ->visible(fn () => $this->openAccounts()->isNotEmpty()),
                        $this->printLastAction(),
                        Action::make('ledger')->label('Student ledger')->link()->icon(Heroicon::OutlinedBookOpen)
                            ->visible(fn () => $this->student() !== null && StudentLedger::canAccess())
                            ->url(fn () => StudentLedger::getUrl(['student' => $this->data['student_id']])),
                    ]),
                ]),
        ]);
    }

    public function pay(): void
    {
        abort_unless(self::canAccess(), 403);
        $student = $this->student();
        abort_unless($student !== null, 404);
        $data = $this->form->getState();
        $enrollment = Enrollment::query()->where('student_id', $student->id)->findOrFail($data['enrollment_id']);

        try {
            $payment = app(PaymentService::class)->record($student, $data, (float) $data['amount'], $enrollment->term_id);
        } catch (ValidationException $e) {
            $map = ['on_account' => 'amount', 'term_id' => 'enrollment_id'];
            throw ValidationException::withMessages(collect($e->errors())->mapWithKeys(fn ($m, $field) => ['data.'.($map[$field] ?? $field) => $m])->all());
        }

        $this->lastPaymentId = $payment->id;
        $this->memo = [];
        $this->form->fill(['student_id' => $student->id, ...$this->blankReceipt(), 'payer' => $data['payer'] ?? null]);
        $this->pickAccount(null);

        Notification::make()->success()
            ->title("OR {$payment->or_no} saved")
            ->body('₱'.number_format((float) $payment->total, 2)." paid on {$enrollment->term->name}. Print the OR from the button below.")
            ->send();
    }
}
