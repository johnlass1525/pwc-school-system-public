<?php

namespace App\Modules\Accounting\Filament\Pages;

use App\Modules\Accounting\Filament\PaymentMenu;
use App\Modules\Accounting\Models\Assessment as AssessmentModel;
use App\Modules\Accounting\Models\PaymentScheme;
use App\Modules\Accounting\Services\AssessmentService;
use App\Modules\Accounting\Services\LedgerService;
use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Registrar\Filament\Pages\Concerns\PicksStudentEnrollment;
use App\Support\Filament\SidebarSection;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Navigation\NavigationItem;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * Assessment: work out and save the fees of a student's enrollment (school year / term),
 * with the payment scheme and installments. Re-assess after adding or dropping subjects.
 */
class Assessment extends Page
{
    use PicksStudentEnrollment;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalculator;

    protected static string|UnitEnum|null $navigationGroup = 'Fees & Assessment';

    protected static ?int $navigationSort = 10;

    protected static ?string $navigationLabel = 'Assessment';

    protected static ?string $title = 'Assessment';

    protected static ?string $slug = 'assessment';

    /** Its User Accounts page under Fees & Assessment. */
    public const PAGE = 'fees.assessment';

    /** Its User Accounts page under Enrollment > Advising & Scheduling (user request 2026-12-18). */
    public const ADVISING_PAGE = 'fees.advising_assessment';

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class) && (bool) auth()->user()?->can('fees.view');
    }

    /**
     * Also listed under Fees & Assessment > Payment as Re-print Student Assessment (Print assessment is on this page).
     * The Fees & Assessment items follow its own page; Enrollment > Advising & Scheduling links it with another page
     * (ADVISING_PAGE, EnrollmentResource).
     */
    public static function getNavigationItems(): array
    {
        $visible = fn (): bool => PageAccess::allowsPage(self::PAGE) && (bool) auth()->user()?->can('fees.view');
        $advisingVisible = fn (): bool => PageAccess::allowsPage(self::ADVISING_PAGE) && (bool) auth()->user()?->can('fees.view');

        return [
            ...array_map(fn ($item) => $item->visible($visible), parent::getNavigationItems()),
            // Enrollment > Advising & Scheduling, right after Advise a student and Search Subject.
            // Listed only for those who have it, so no empty dropdown shows (the sidebar keeps hidden dropdowns).
            ...($advisingVisible() ? [
                SidebarSection::forPage('Advising & Scheduling', 'Enrollment'),
                NavigationItem::make('Assessment')->group('Enrollment')->parentItem('Advising & Scheduling')->sort(3)
                    ->url(fn (): string => static::getUrl())
                    ->activeWhen(fn (): bool => false), // the page itself is shown as Fees & Assessment > Assessment
            ] : []),
            ...($visible() ? [
                PaymentMenu::parent(),
                PaymentMenu::link('Re-print Student Assessment', 'reprint_assessment', static::getUrl(), fn (): bool => false),
            ] : []),
        ];
    }

    public static function canAssess(): bool
    {
        return (bool) auth()->user()?->can('fees.assess');
    }

    public function mount(): void
    {
        $this->form->fill([...$this->pickerDefaults(), 'payment_scheme_id' => null, 'optional_fee_ids' => []]);
        $this->data['payment_scheme_id'] = $this->saved()?->payment_scheme_id;
        $this->data['optional_fee_ids'] = array_map('strval', $this->saved()?->optional_fee_ids ?? []);
    }

    protected function afterPick(): void
    {
        $this->forget();
        $this->data['payment_scheme_id'] = $this->saved()?->payment_scheme_id;
        $this->data['optional_fee_ids'] = array_map('strval', $this->saved()?->optional_fee_ids ?? []);
    }

    /** @return array<int, int> optional fees ticked on the page */
    private function optionalFeeIds(): array
    {
        return array_map('intval', array_values($this->data['optional_fee_ids'] ?? []));
    }

    public function saved(): ?AssessmentModel
    {
        $e = $this->enrollment();

        return $this->remember('saved:'.$e?->id, fn () => $e ? AssessmentModel::query()->with(['lines', 'installments', 'scheme', 'assessor'])->where('enrollment_id', $e->id)->first() : null);
    }

    private function scheme(): ?PaymentScheme
    {
        $id = $this->data['payment_scheme_id'] ?? null;

        return $id ? PaymentScheme::query()->find($id) : null;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->columns(['default' => 1, 'md' => 2])->components([
            ...$this->pickerComponents(),

            Section::make('Student')
                ->columnSpanFull()
                ->visible(fn () => $this->enrollment() !== null)
                ->schema(fn () => $this->studentEntries()),

            Section::make('Assessment')
                ->columnSpanFull()
                ->visible(fn () => $this->enrollment() !== null)
                ->description(fn () => ($s = $this->saved())
                    ? sprintf('Saved %s by %s. Re-assess after adding or dropping subjects.', $s->assessed_at?->format('M j, Y g:i A'), $s->assessor?->name ?? '-')
                    : 'Not assessed yet. Check the fees below, choose the payment scheme, then save.')
                ->schema(fn () => [
                    Select::make('payment_scheme_id')
                        ->label('Payment scheme')
                        ->placeholder('Full payment (no scheme)')
                        ->options(fn () => ($e = $this->enrollment()) ? app(AssessmentService::class)->schemes($e)
                            ->mapWithKeys(fn (PaymentScheme $s) => [$s->id => $s->name.((float) $s->tuition_discount_percent > 0 ? " ({$s->tuition_discount_percent}% off tuition)" : '')]) : [])
                        ->live()
                        ->disabled(! self::canAssess()),
                    CheckboxList::make('optional_fee_ids')
                        ->label('Optional fees')
                        ->helperText('Charged only when ticked.')
                        ->options(fn () => ($e = $this->enrollment()) ? app(AssessmentService::class)->optionalFees($e)
                            ->mapWithKeys(fn ($fee) => [(string) $fee->id => $fee->name.' (₱'.number_format((float) $fee->amount, 2).')'])->all() : [])
                        ->visible(fn () => ($e = $this->enrollment()) && app(AssessmentService::class)->optionalFees($e)->isNotEmpty())
                        ->columns(2)
                        ->live()
                        ->disabled(! self::canAssess()),
                    View::make('accounting::assessment-preview')
                        ->viewData(fn () => $this->previewData()),
                ]),
        ]);
    }

    /** @return array<string, mixed> */
    public function previewData(): array
    {
        $e = $this->enrollment();
        if (! $e) {
            return ['result' => null];
        }

        return $this->remember('preview:'.$e->id.':'.($this->data['payment_scheme_id'] ?? '').':'.implode(',', $this->optionalFeeIds()), fn () => [
            'result' => app(AssessmentService::class)->compute($e, $this->scheme(), $this->optionalFeeIds()),
            'saved' => $this->saved(),
            'account' => $this->saved() ? app(LedgerService::class)->account($e) : null,
            'otherPayments' => app(LedgerService::class)->otherPayments($e),
            'subjects' => app(AssessmentService::class)->carriedSubjects($e),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('assess')
                ->footer([
                    Actions::make([
                        Action::make('assess')
                            ->label(fn () => $this->saved() ? 'Re-assess' : 'Save assessment')
                            ->icon(Heroicon::OutlinedCheckCircle)
                            ->submit('assess')
                            ->visible(fn () => $this->enrollment() !== null && self::canAssess()),
                        Action::make('print')
                            ->label('Print assessment')
                            ->icon(Heroicon::OutlinedPrinter)
                            ->color('gray')
                            ->visible(fn () => $this->saved() !== null)
                            ->url(fn () => route('fees-documents.assessment', $this->enrollment()), shouldOpenInNewTab: true),
                        Action::make('pay')
                            ->label('Go to payment')
                            ->link()
                            ->icon(Heroicon::OutlinedBanknotes)
                            ->visible(fn () => $this->saved() !== null && Payment::canAccess())
                            ->url(fn () => Payment::getUrl(['student' => $this->data['student_id']])),
                    ]),
                ]),
        ]);
    }

    public function assess(): void
    {
        abort_unless(self::canAccess() && self::canAssess(), 403);
        $enrollment = $this->enrollment();
        abort_unless($enrollment !== null, 404);

        try {
            $saved = app(AssessmentService::class)->assess($enrollment, $this->scheme(), null, $this->optionalFeeIds());
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(collect($e->errors())->mapWithKeys(fn ($m, $field) => ["data.{$field}" => $m])->all());
        }

        $this->forget();
        Notification::make()->success()
            ->title('Assessment saved')
            ->body(sprintf('%s: ₱%s', $enrollment->term->name, number_format((float) $saved->net, 2)))
            ->send();

        // Then the student's payment, for whoever takes payments (user request 2026-12-18).
        if (Payment::canAccess()) {
            $this->redirect(Payment::getUrl(['student' => $enrollment->student_id, 'term' => $enrollment->term_id]));
        }
    }
}
