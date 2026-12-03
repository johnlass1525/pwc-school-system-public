<?php

namespace App\Modules\Accounting\Filament\Pages;

use App\Support\Forms\YearSemesterPicker;
use App\Modules\Accounting\Enums\PaymentMethod;
use App\Modules\Accounting\Models\Payment as PaymentModel;
use App\Modules\Accounting\Services\LedgerService;
use App\Modules\Accounting\Services\PaymentService;
use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Students\Models\Student;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * Cashier: one official receipt for a student, paying on account (assessed fees and back accounts,
 * oldest first unless a term is chosen) and/or non-tuition items.
 */
class Payment extends Page
{
    protected static string|UnitEnum|null $navigationGroup = 'Fees & Assessment';

    protected static ?string $navigationParentItem = \App\Modules\Accounting\Filament\PaymentMenu::LABEL;

    protected static ?int $navigationSort = \App\Modules\Accounting\Filament\PaymentMenu::SORT['assessed_fees'];

    protected static ?string $navigationLabel = 'Assessed Fees (Enrollment)';

    protected static ?string $title = 'Assessed fees (Enrollment)';

    protected static ?string $slug = 'payment';

    /** @var array<string, mixed> */
    public ?array $data = [];

    public ?int $lastPaymentId = null;

    private array $memo = [];

    /** Listed under Fees & Assessment > Payment. */
    public static function getNavigationItems(): array
    {
        return [\App\Modules\Accounting\Filament\PaymentMenu::parent(), ...parent::getNavigationItems()];
    }

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class) && (bool) auth()->user()?->can('fees.collect');
    }

    public function mount(): void
    {
        $this->form->fill($this->blank(request()->integer('student') ?: null));
        $this->setTerm(request()->integer('term') ?: $this->defaultTermId());
        $this->data['payer'] = $this->student()?->full_name;
    }

    /** No balance anywhere: suggest the downpayment for the first term open for enrollment. */
    private function defaultTermId(): ?int
    {
        $student = $this->student();
        if (! $student || app(LedgerService::class)->accounts($student)->sum('balance') > 0) {
            return null;
        }

        return array_key_first(array_filter(
            app(PaymentService::class)->payableTerms($student),
            fn (string $label) => str_contains($label, 'downpayment'),
        ));
    }

    /** @return array<string, mixed> */
    private function blank(?int $studentId): array
    {
        return [
            'student_id' => $studentId,
            'term_id' => null,
            'or_no' => app(PaymentService::class)->nextOrNo(),
            'paid_on' => today()->toDateString(),
            'method' => PaymentMethod::Cash->value,
            'on_account' => null,
            'items' => [],
            'payer' => null,
            'check_no' => null,
            'bank' => null,
            'check_date' => null,
            'reference_no' => null,
            'remarks' => null,
        ];
    }

    public function student(): ?Student
    {
        $id = $this->data['student_id'] ?? null;

        return $this->memo["student:{$id}"] ??= $id ? Student::query()->find($id) : null;
    }

    /** @return array<string, mixed> */
    public function accountData(): array
    {
        $student = $this->student();
        if (! $student) {
            return ['accounts' => collect()];
        }

        return $this->memo["accounts:{$student->id}"] ??= [
            'student' => $student,
            'accounts' => app(LedgerService::class)->accounts($student),
            'pending' => app(LedgerService::class)->pendingDownpayments($student),
        ];
    }

    private function method(Get $get): ?PaymentMethod
    {
        $value = $get('method');

        return $value instanceof PaymentMethod ? $value : PaymentMethod::tryFrom((string) $value);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->columns(['default' => 1, 'md' => 2])->components([
            Select::make('student_id')
                ->label('Student ID')
                ->placeholder('Search by student ID or name')
                ->searchable()
                ->live()
                ->columnSpanFull()
                ->getSearchResultsUsing(fn (string $search) => Student::query()
                    ->where(fn ($q) => $q->where('student_no', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhere('first_name', 'like', "%{$search}%"))
                    ->orderBy('last_name')->limit(20)->get()
                    ->mapWithKeys(fn (Student $s) => [$s->id => "{$s->student_no} - {$s->full_name}"]))
                ->getOptionLabelUsing(fn ($value) => ($s = Student::find($value)) ? "{$s->student_no} - {$s->full_name}" : null)
                ->afterStateUpdated(function () {
                    $this->memo = [];
                    $this->setTerm($this->defaultTermId());
                    $this->data['payer'] = $this->student()?->full_name;
                }),

            Section::make('Account')
                ->columnSpanFull()
                ->visible(fn () => $this->student() !== null)
                ->schema([View::make('accounting::account-summary')->viewData(fn () => $this->accountData())]),

            Section::make('Official receipt')
                ->columnSpanFull()
                ->visible(fn () => $this->student() !== null)
                ->columns(['default' => 1, 'md' => 3])
                ->schema([
                    TextInput::make('or_no')->label('OR no.')->required()->maxLength(30),
                    DatePicker::make('paid_on')->label('Date')->required()->maxDate(today()),
                    TextInput::make('payer')->label('Received from')->maxLength(255),

                    TextInput::make('on_account')
                        ->label('Amount paid on account')
                        ->helperText('Tuition and fees, or the downpayment before enrollment. Without a term it goes to the oldest balance first.')
                        ->numeric()->minValue(0)->step(0.01)->prefix('₱'),
                    ...YearSemesterPicker::tap(YearSemesterPicker::make('term_id', YearSemesterPicker::terms(
                        scope: fn ($query) => $query->whereIn('terms.id', ($s = $this->student()) ? array_keys(app(PaymentService::class)->payableTerms($s)) : [])), startOnCurrent: false),
                        fn (Select $term) => $term->label('Semester to pay / downpayment for')->placeholder('Oldest balance first')),
                    Select::make('method')->label('Paid by')->options(PaymentMethod::class)->required()->live(),

                    TextInput::make('check_no')->label('Check no.')->maxLength(50)
                        ->visible(fn (Get $get) => $this->method($get) === PaymentMethod::Check)->required(fn (Get $get) => $this->method($get) === PaymentMethod::Check),
                    TextInput::make('bank')->maxLength(100)
                        ->visible(fn (Get $get) => $this->method($get) === PaymentMethod::Check)->required(fn (Get $get) => $this->method($get) === PaymentMethod::Check),
                    DatePicker::make('check_date')->label('Check date')
                        ->visible(fn (Get $get) => $this->method($get) === PaymentMethod::Check),
                    TextInput::make('reference_no')->label('Approval / reference no.')->maxLength(100)
                        ->visible(fn (Get $get) => $this->method($get) === PaymentMethod::Card)->required(fn (Get $get) => $this->method($get) === PaymentMethod::Card),

                    Repeater::make('items')
                        ->label('Other payments (non-tuition)')
                        ->helperText('E.g. transcript, certification, ID replacement.')
                        ->schema([
                            TextInput::make('description')->required()->maxLength(255)->placeholder('Transcript of records'),
                            TextInput::make('amount')->numeric()->required()->minValue(0.01)->prefix('₱'),
                        ])
                        ->columns(2)
                        ->defaultItems(0)
                        ->addActionLabel('Add other payment')
                        ->columnSpanFull(),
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
                            ->visible(fn () => $this->student() !== null),
                        Action::make('printLast')
                            ->label(fn () => 'Print OR '.PaymentModel::query()->whereKey($this->lastPaymentId)->value('or_no'))
                            ->icon(Heroicon::OutlinedPrinter)
                            ->color('gray')
                            ->visible(fn () => $this->lastPaymentId !== null)
                            ->url(fn () => route('fees-documents.receipt', $this->lastPaymentId), shouldOpenInNewTab: true),
                        Action::make('ledger')->label('Student ledger')->link()->icon(Heroicon::OutlinedBookOpen)
                            ->visible(fn () => $this->student() !== null && StudentLedger::canAccess())
                            ->url(fn () => StudentLedger::getUrl(['student' => $this->data['student_id']])),
                    ]),
                ]),
        ]);
    }

    /** Set the term to pay and its school year dropdown. */
    private function setTerm(?int $termId): void
    {
        $this->data['term_id'] = $termId;
        $this->data[YearSemesterPicker::yearField('term_id')] = $termId
            ? \App\Modules\Registrar\Models\Term::query()->with('schoolYear')->find($termId)?->schoolYear?->name
            : \App\Modules\Registrar\Models\SchoolYear::query()->where('is_current', true)->value('name');
    }

    public function pay(): void
    {
        abort_unless(self::canAccess(), 403);
        $student = $this->student();
        abort_unless($student !== null, 404);
        $data = $this->form->getState();

        try {
            $payment = app(PaymentService::class)->record(
                $student,
                $data,
                (float) ($data['on_account'] ?? 0),
                ($data['term_id'] ?? null) ? (int) $data['term_id'] : null,
                array_values($data['items'] ?? []),
            );
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(collect($e->errors())->mapWithKeys(fn ($m, $field) => ["data.{$field}" => $m])->all());
        }

        $this->lastPaymentId = $payment->id;
        $this->memo = [];
        $this->form->fill([...$this->blank($student->id), 'payer' => $data['payer'] ?? null]);
        $this->setTerm($this->defaultTermId());

        Notification::make()->success()
            ->title("OR {$payment->or_no} saved")
            ->body('₱'.number_format((float) $payment->total, 2).' received. Print the OR from the button below.')
            ->send();
    }
}
