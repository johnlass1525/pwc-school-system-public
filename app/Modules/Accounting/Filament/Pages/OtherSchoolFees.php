<?php

namespace App\Modules\Accounting\Filament\Pages;

use App\Modules\Accounting\Filament\Pages\Concerns\TakesOfficialReceipt;
use App\Modules\Accounting\Filament\PaymentMenu;
use App\Modules\Accounting\Models\Fee;
use App\Modules\Accounting\Services\OtherSchoolFeeService;
use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Registrar\Models\SchoolYear;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * Payment > Other School Fees (old system's "Other School Fees"): a student pays fees from the school year's list
 * of other school fees (books, uniforms, tours, IDs...) on one OR. The list price fills the amount; fees listed at
 * ₱1.00 or ₱0.00 in the old list have the amount typed in.
 */
class OtherSchoolFees extends Page
{
    use TakesOfficialReceipt;

    protected static string|UnitEnum|null $navigationGroup = PaymentMenu::GROUP;

    protected static ?string $navigationParentItem = PaymentMenu::LABEL;

    protected static ?int $navigationSort = PaymentMenu::SORT['other_school_fees'];

    protected static ?string $navigationLabel = 'Other School Fees';

    protected static ?string $title = 'Other school fees';

    protected static ?string $slug = 'other-school-fees';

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
        $this->form->fill([
            ...$this->data,
            'school_year_id' => SchoolYear::query()->where('is_current', true)->value('id'),
            'items' => [],
            ...$this->blankReceipt(),
        ]);
    }

    /** @return Collection<int, Fee> keyed by id */
    private function feeList(): Collection
    {
        $yearId = (int) ($this->data['school_year_id'] ?? 0);

        return $this->memo["list:{$yearId}"] ??= app(OtherSchoolFeeService::class)->list($yearId)->keyBy('id');
    }

    /** Amount of a row: list price × quantity, or left for the cashier when the list has no set price. */
    private function fillAmount(Get $get, Set $set): void
    {
        $fee = $this->feeList()->get((int) $get('fee_id'));
        $set('amount', $fee && OtherSchoolFeeService::hasSetPrice($fee)
            ? number_format((float) $fee->amount * max(1, (int) $get('quantity')), 2, '.', '')
            : null);
    }

    private function total(): float
    {
        return round(collect($this->data['items'] ?? [])->sum(fn ($i) => (float) ($i['amount'] ?? 0)), 2);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->columns(['default' => 1, 'md' => 2])->components([
            $this->studentField(fn () => null),

            Section::make('Fees to pay')
                ->columnSpanFull()
                ->visible(fn () => $this->student() !== null)
                ->schema([
                    Select::make('school_year_id')
                        ->label('School year (fee list)')
                        ->options(fn () => SchoolYear::query()->orderByDesc('starts_on')->pluck('name', 'id')->all())
                        ->required()
                        ->live()
                        ->afterStateUpdated(fn (Set $set) => $set('items', [])),
                    Repeater::make('items')
                        ->hiddenLabel()
                        ->schema([
                            Select::make('fee_id')
                                ->label('Fee')
                                ->options(fn () => $this->feeList()->mapWithKeys(fn (Fee $fee) => [
                                    $fee->id => $fee->name.' · '.(OtherSchoolFeeService::hasSetPrice($fee) ? '₱'.number_format((float) $fee->amount, 2) : 'amount typed'),
                                ])->all())
                                ->searchable()
                                ->required()
                                ->live()
                                ->afterStateUpdated(fn (Get $get, Set $set) => $this->fillAmount($get, $set))
                                ->columnSpan(['md' => 3]),
                            TextInput::make('quantity')->label('Qty')->integer()->minValue(1)->default(1)->required()
                                ->live(onBlur: true)
                                ->afterStateUpdated(fn (Get $get, Set $set) => $this->fillAmount($get, $set)),
                            TextInput::make('amount')->numeric()->required()->minValue(0.01)->step(0.01)->prefix('₱')->live(onBlur: true)
                                ->columnSpan(['md' => 2]),
                        ])
                        ->columns(['default' => 1, 'md' => 6])
                        ->defaultItems(0)
                        ->addActionLabel('Add fee'),
                    Text::make(fn () => 'Total: ₱'.number_format($this->total(), 2))->weight('bold'),
                ]),

            Section::make('Official receipt')
                ->columnSpanFull()
                ->visible(fn () => $this->student() !== null)
                ->columns(['default' => 1, 'md' => 3])
                ->schema([...$this->receiptFields(), TextInput::make('remarks')->maxLength(255)->columnSpanFull()]),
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
                            ->visible(fn () => $this->student() !== null),
                        $this->printLastAction(),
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

        try {
            $payment = app(OtherSchoolFeeService::class)->pay($student, (int) $data['school_year_id'], $data, $data['items'] ?? []);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(collect($e->errors())->mapWithKeys(fn ($m, $field) => ["data.{$field}" => $m])->all());
        }

        $this->lastPaymentId = $payment->id;
        $this->memo = [];
        $this->form->fill([
            'student_id' => $student->id, 'school_year_id' => $data['school_year_id'], 'items' => [],
            ...$this->blankReceipt(), 'payer' => $data['payer'] ?? null,
        ]);

        Notification::make()->success()
            ->title("OR {$payment->or_no} saved")
            ->body('₱'.number_format((float) $payment->total, 2).' received for other school fees. Print the OR from the button below.')
            ->send();
    }
}
