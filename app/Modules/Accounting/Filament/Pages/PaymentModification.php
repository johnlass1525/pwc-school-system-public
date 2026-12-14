<?php

namespace App\Modules\Accounting\Filament\Pages;

use App\Modules\Accounting\Enums\LineKind;
use App\Modules\Accounting\Enums\PaymentMethod;
use App\Modules\Accounting\Filament\PaymentMenu;
use App\Modules\Accounting\Models\Assessment;
use App\Modules\Accounting\Models\Payment;
use App\Modules\Accounting\Models\PaymentLine;
use App\Modules\Accounting\Models\PaymentModification as Modification;
use App\Modules\Accounting\Models\PaymentScheme;
use App\Modules\Accounting\Services\PaymentModificationService;
use App\Modules\Accounting\Services\PaymentService;
use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\Term;
use App\Support\Forms\YearSemesterPicker;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * Fee maintenance > Payment modification (old system's "Payment modification main page"): correct an error in
 * an encoded payment. Pick the OR, then the operation; each change asks for a reason and is listed below.
 */
class PaymentModification extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|UnitEnum|null $navigationGroup = 'Fees & Assessment';

    protected static ?string $navigationParentItem = PaymentMenu::LABEL;

    protected static ?int $navigationSort = PaymentMenu::SORT['modifications'];

    protected static ?string $navigationLabel = 'Modifications';

    protected static ?string $title = 'Payment modification';

    protected static ?string $slug = 'payment-modification';

    /** @var array<string, mixed> */
    public ?array $data = [];

    /** Listed under Fees & Assessment > Payment. */
    public static function getNavigationItems(): array
    {
        return [PaymentMenu::parent(), ...parent::getNavigationItems()];
    }

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class) && (bool) auth()->user()?->can('fees.modify');
    }

    public function getSubheading(): ?string
    {
        return 'Note: use an operation only if there is an error in payment encoding. To void a payment, cancel the OR on Official receipts.';
    }

    public function mount(): void
    {
        $orNo = (string) request()->query('or', '');
        $this->form->fill(['payment_id' => $orNo !== '' ? Payment::query()->where('or_no', $orNo)->value('id') : null]);
    }

    public function payment(): ?Payment
    {
        $id = $this->data['payment_id'] ?? null;

        return $id ? Payment::query()->with(['student', 'lines.term', 'lines.enrollment.term', 'receiver'])->find($id) : null;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Select::make('payment_id')
                ->label('Official receipt')
                ->placeholder('Search by OR number, student ID or name')
                ->searchable()
                ->live()
                ->getSearchResultsUsing(fn (string $search) => Payment::query()->with('student')
                    ->where(fn ($query) => $query->where('or_no', 'like', "%{$search}%")
                        ->orWhereHas('student', fn ($s) => $s->where('student_no', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%")->orWhere('first_name', 'like', "%{$search}%")))
                    ->latest('paid_on')->limit(25)->get()
                    ->mapWithKeys(fn (Payment $p) => [$p->id => self::label($p)]))
                ->getOptionLabelUsing(fn ($value) => ($p = Payment::query()->with('student')->find($value)) ? self::label($p) : null)
                ->afterStateUpdated(fn () => $this->resetTable()),
        ]);
    }

    private static function label(Payment $p): string
    {
        return "OR {$p->or_no} · {$p->paid_on?->format('M j, Y')} · {$p->student?->student_no} {$p->student?->full_name} · ₱".number_format((float) $p->total, 2)
            .($p->isCancelled() ? ' (cancelled)' : '');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Payment')->schema([EmbeddedSchema::make('form')]),

            Section::make('Current payment information')
                ->visible(fn () => $this->payment() !== null)
                ->schema(fn () => $this->paymentEntries()),

            Section::make('Operation')
                ->description('Click the desired operation. Each change asks for the reason and is kept in the history below.')
                ->visible(fn () => $this->payment() !== null && ! $this->payment()->isCancelled())
                ->schema([
                    Actions::make([
                        $this->changeAmountAction(),
                        $this->changeDateAction(),
                        $this->changeModeAction(),
                        $this->changeTermAction(),
                        $this->changeDownpaymentOrAction(),
                        $this->changeScheduleAction(),
                        $this->changePaymentInfoAction(),
                        $this->changeOrAction(),
                    ]),
                ]),

            Text::make('This OR is cancelled, so it can\'t be changed.')->color('danger')
                ->visible(fn () => $this->payment()?->isCancelled() === true),
            Text::make('Choose the official receipt to correct.')->visible(fn () => $this->payment() === null),

            EmbeddedTable::make()->visible(fn () => $this->payment() !== null),
        ]);
    }

    /** @return array<int, mixed> */
    private function paymentEntries(): array
    {
        $p = $this->payment();
        if (! $p) {
            return [];
        }
        $entry = fn (string $name, string $label, mixed $state) => TextEntry::make($name)->label($label)->state($state)->placeholder('-');
        $peso = fn ($v) => '₱'.number_format((float) $v, 2);

        return [
            Grid::make(['default' => 1, 'sm' => 2, 'lg' => 4])->schema([
                $entry('p_or', 'OR number', $p->or_no)->weight('bold'),
                $entry('p_student', 'Student', "{$p->student?->student_no} - {$p->student?->full_name}"),
                $entry('p_date', 'Date of payment', $p->paid_on?->format('F j, Y')),
                $entry('p_total', 'Amount paid', $peso($p->total))->weight('bold'),
                $entry('p_method', 'Payment info', collect([$p->method?->getLabel(), $p->check_no ? "check {$p->check_no}" : null, $p->bank, $p->check_date?->format('M j, Y'), $p->reference_no])->filter()->implode(' · ')),
                $entry('p_mode', 'Payment mode', $this->modeLabel($p)),
                $entry('p_schedule', 'Payment schedule', $p->schedule),
                $entry('p_status', 'Status', $p->status)->badge(),
                $entry('p_lines', 'Applied to', $p->lines->map(fn (PaymentLine $l) => "{$l->description} · {$l->term?->name} · {$peso($l->amount)}")->all())
                    ->listWithLineBreaks()->columnSpanFull(),
            ]),
        ];
    }

    private function modeLabel(Payment $p): ?string
    {
        $ids = $p->lines->pluck('enrollment_id')->filter()->unique();

        return Assessment::query()->with('scheme')->whereIn('enrollment_id', $ids)->get()
            ->map(fn (Assessment $a) => $a->scheme?->name ?? 'Full payment')->unique()->implode(', ') ?: null;
    }

    private function reasonField(): Textarea
    {
        return Textarea::make('reason')->label('Reason for the change')->required()->minLength(5)->maxLength(255)->rows(2)
            ->placeholder('e.g. encoded 1,500 instead of 15,000; check details were wrong');
    }

    /** @return array<int, string> line id => "Tuition · 2026-2027 1st Semester · ₱2,500.00" */
    private function lineOptions(): array
    {
        return $this->payment()?->lines->mapWithKeys(fn (PaymentLine $l) => [$l->id => "{$l->description} · {$l->term?->name} · ₱".number_format((float) $l->amount, 2)])->all() ?? [];
    }

    private function lineField(): Select
    {
        // Shown (and required) only when the OR has more than one line; with one line, line() takes it. A hidden
        // required field would fail validation with no message on screen, so Save would seem to do nothing.
        return Select::make('line_id')->label('Payment line')->options(fn () => $this->lineOptions())->required(fn () => count($this->lineOptions()) > 1)
            ->default(fn () => count($this->lineOptions()) === 1 ? array_key_first($this->lineOptions()) : null)
            ->visible(fn () => count($this->lineOptions()) > 1)->dehydratedWhenHidden();
    }

    private function line(array $data): PaymentLine
    {
        return PaymentLine::query()->findOrFail($data['line_id'] ?? array_key_first($this->lineOptions()));
    }

    /** Run a change; show validation messages as a notification and keep the modal open. */
    private function run(Action $action, callable $change, string $done): void
    {
        try {
            $change(app(PaymentModificationService::class), $this->payment());
        } catch (ValidationException $e) {
            Notification::make()->danger()->title('Not changed')->body(collect($e->errors())->flatten()->first())->send();
            $action->halt();
        }

        Notification::make()->success()->title($done)->send();
        $this->resetTable();
    }

    private function operation(string $name, string $operation, Heroicon $icon): Action
    {
        return Action::make($name)
            ->label(Modification::OPERATIONS[$operation])
            ->icon($icon)
            ->link()
            ->color('primary')
            ->modalWidth('lg')
            ->modalDescription(fn () => ($p = $this->payment()) ? self::label($p) : null)
            ->modalSubmitActionLabel('Save change')
            ->disabled(fn () => $this->payment() === null || $this->payment()->isCancelled());
    }

    public function changeAmountAction(): Action
    {
        return $this->operation('changeAmount', 'amount', Heroicon::OutlinedBanknotes)
            ->fillForm(fn () => ['amount' => count($this->lineOptions()) === 1 ? (float) $this->payment()->lines->first()->amount : null])
            ->schema([
                $this->lineField(),
                TextInput::make('amount')->label('Correct amount paid')->numeric()->minValue(0.01)->maxValue(9999999999.99)->step(0.01)->prefix('₱')->required(),
                $this->reasonField(),
            ])
            ->action(fn (array $data, Action $action) => $this->run($action,
                fn (PaymentModificationService $s, Payment $p) => $s->changeAmount($p, $this->line($data), (float) $data['amount'], $data['reason']),
                'Amount paid changed'));
    }

    public function changeDateAction(): Action
    {
        return $this->operation('changeDate', 'date', Heroicon::OutlinedCalendarDays)
            ->fillForm(fn () => ['paid_on' => $this->payment()?->paid_on?->toDateString()])
            ->schema([
                DatePicker::make('paid_on')->label('Correct date of payment')->maxDate(today())->required(),
                $this->reasonField(),
            ])
            ->action(fn (array $data, Action $action) => $this->run($action,
                fn (PaymentModificationService $s, Payment $p) => $s->changeDate($p, $data['paid_on'], $data['reason']),
                'Date of payment changed'));
    }

    /** @return array<int, string> enrollment id => term name, for the OR's assessed terms */
    private function assessedTerms(): array
    {
        $ids = $this->payment()?->lines->pluck('enrollment_id')->filter()->unique() ?? collect();

        return Enrollment::query()->with('term')->whereIn('id', $ids)->whereHas('assessment')->get()
            ->mapWithKeys(fn (Enrollment $e) => [$e->id => $e->term->name])->all();
    }

    public function changeModeAction(): Action
    {
        return $this->operation('changeMode', 'mode', Heroicon::OutlinedArrowsRightLeft)
            ->fillForm(fn () => ['enrollment_id' => count($this->assessedTerms()) === 1 ? array_key_first($this->assessedTerms()) : null])
            ->schema([
                ...YearSemesterPicker::tap(YearSemesterPicker::make('enrollment_id', YearSemesterPicker::enrollments(fn () => Enrollment::query()->with('term.schoolYear')
                    ->whereIn('id', array_keys($this->assessedTerms()))->get())),
                    fn (Select $semester) => $semester->required()->live()->helperText('The OR\'s terms that are assessed.')),
                Select::make('payment_scheme_id')->label('Correct payment mode')->placeholder('Full payment')
                    ->options(fn (Get $get) => ($e = Enrollment::query()->with('term')->find($get('enrollment_id')))
                        ? PaymentScheme::query()->where('school_year_id', $e->term->school_year_id)->where('is_active', true)->orderBy('name')->pluck('name', 'id') : []),
                Text::make('The term is re-assessed with the new mode (discount and installments change; payments stay).'),
                $this->reasonField(),
            ])
            ->action(fn (array $data, Action $action) => $this->run($action,
                fn (PaymentModificationService $s, Payment $p) => $s->changeMode(
                    Enrollment::query()->findOrFail($data['enrollment_id']),
                    filled($data['payment_scheme_id'] ?? null) ? PaymentScheme::query()->findOrFail($data['payment_scheme_id']) : null,
                    $data['reason'], $p),
                'Payment mode changed'));
    }

    /** @return array<int, int> terms a payment line can be moved to: payable terms and the student's enrolled terms */
    private function correctableTermIds(): array
    {
        $p = $this->payment();
        if (! $p) {
            return [];
        }

        return array_values(array_unique([
            ...array_keys(app(PaymentService::class)->payableTerms($p->student)),
            ...Enrollment::query()->where('student_id', $p->student_id)->pluck('term_id')->all(),
        ]));
    }

    public function changeTermAction(): Action
    {
        return $this->operation('changeTerm', 'term', Heroicon::OutlinedAcademicCap)
            ->schema([
                $this->lineField(),
                ...YearSemesterPicker::tap(YearSemesterPicker::make('term_id', YearSemesterPicker::terms(scope: fn ($query) => $query->whereIn('terms.id', $this->correctableTermIds()))),
                    fn (Select $term) => $term->required()
                        ->helperText('A term the student is enrolled and assessed in: paid on that account. Otherwise: a downpayment for it.')),
                $this->reasonField(),
            ])
            ->action(fn (array $data, Action $action) => $this->run($action,
                fn (PaymentModificationService $s, Payment $p) => $s->changeTerm($p, $this->line($data), Term::query()->findOrFail($data['term_id']), $data['reason']),
                'School year / term changed'));
    }

    public function changeDownpaymentOrAction(): Action
    {
        return $this->operation('changeDownpaymentOr', 'or_no_downpayment', Heroicon::OutlinedReceiptPercent)
            ->visible(fn () => $this->payment()?->lines->every(fn (PaymentLine $l) => $l->kind === LineKind::Downpayment) ?? false)
            ->schema([
                TextInput::make('or_no')->label('Correct OR number')->required()->maxLength(30),
                $this->reasonField(),
            ])
            ->action(fn (array $data, Action $action) => $this->run($action,
                fn (PaymentModificationService $s, Payment $p) => $s->changeOrNo($p, $data['or_no'], $data['reason'], downpaymentOnly: true),
                'OR number changed'));
    }

    public function changeScheduleAction(): Action
    {
        return $this->operation('changeSchedule', 'schedule', Heroicon::OutlinedListBullet)
            ->fillForm(fn () => ['schedule' => $this->payment()?->schedule])
            ->schema([
                Select::make('schedule')->label('Payment is for')->placeholder('Not set')
                    ->options(fn () => collect(app(PaymentModificationService::class)->scheduleOptions($this->payment()))->mapWithKeys(fn ($l) => [$l => $l])->all()),
                $this->reasonField(),
            ])
            ->action(fn (array $data, Action $action) => $this->run($action,
                fn (PaymentModificationService $s, Payment $p) => $s->changeSchedule($p, $data['schedule'] ?? null, $data['reason']),
                'Payment schedule changed'));
    }

    public function changePaymentInfoAction(): Action
    {
        return $this->operation('changePaymentInfo', 'payment_info', Heroicon::OutlinedCreditCard)
            ->fillForm(fn () => ($p = $this->payment()) ? [
                'method' => $p->method?->value, 'check_no' => $p->check_no, 'bank' => $p->bank,
                'check_date' => $p->check_date?->toDateString(), 'reference_no' => $p->reference_no, 'payer' => $p->payer,
            ] : [])
            ->schema([
                Select::make('method')->label('Paid by')->options(PaymentMethod::class)->required()->live(),
                Grid::make(2)->visible(fn (Get $get) => self::method($get) === PaymentMethod::Check)->schema([
                    TextInput::make('check_no')->label('Check no.')->maxLength(50)->required(),
                    TextInput::make('bank')->maxLength(100)->required(),
                    DatePicker::make('check_date')->label('Check date'),
                ]),
                TextInput::make('reference_no')->label('Approval / reference no.')->maxLength(100)->required()
                    ->visible(fn (Get $get) => self::method($get) === PaymentMethod::Card),
                TextInput::make('payer')->label('Paid by (name)')->maxLength(255),
                $this->reasonField(),
            ])
            ->action(fn (array $data, Action $action) => $this->run($action,
                fn (PaymentModificationService $s, Payment $p) => $s->changePaymentInfo($p, $data, $data['reason']),
                'Payment info changed'));
    }

    public function changeOrAction(): Action
    {
        return $this->operation('changeOr', 'or_no', Heroicon::OutlinedHashtag)
            ->visible(fn () => (bool) auth()->user()?->can('fees.cancel'))
            ->schema([
                TextInput::make('or_no')->label('Correct OR number')->required()->maxLength(30),
                $this->reasonField(),
            ])
            ->action(fn (array $data, Action $action) => $this->run($action,
                fn (PaymentModificationService $s, Payment $p) => $s->changeOrNo($p, $data['or_no'], $data['reason']),
                'OR number changed'));
    }

    private static function method(Get $get): ?PaymentMethod
    {
        $value = $get('method');

        return $value instanceof PaymentMethod ? $value : PaymentMethod::tryFrom((string) $value);
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Modification history')
            ->query(fn () => Modification::query()->with('user')->where('payment_id', $this->data['payment_id'] ?? 0)->latest('id'))
            ->paginated([10, 25])
            ->columns([
                TextColumn::make('created_at')->label('When')->dateTime('M j, Y g:i A'),
                TextColumn::make('operation')->label('Change')->formatStateUsing(fn (string $state) => Modification::OPERATIONS[$state] ?? $state)->badge()->color('gray'),
                TextColumn::make('old_values')->label('From')->state(fn (Modification $r) => self::describe($r->old_values ?? []))->listWithLineBreaks(),
                TextColumn::make('new_values')->label('To')->state(fn (Modification $r) => self::describe($r->new_values ?? []))->listWithLineBreaks(),
                TextColumn::make('reason')->wrap(),
                TextColumn::make('user.name')->label('By')->placeholder('-'),
            ])
            ->emptyStateHeading('No changes yet');
    }

    /** @return array<int, string> */
    private static function describe(array $values): array
    {
        return collect($values)->map(fn ($v, $k) => str_replace('_', ' ', ucfirst((string) $k)).': '.(is_float($v) || is_int($v) ? number_format((float) $v, 2) : ($v ?? '-')))->values()->all();
    }
}
