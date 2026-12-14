<?php

namespace App\Modules\Accounting\Filament\Pages\Concerns;

use App\Modules\Accounting\Enums\PaymentMethod;
use App\Modules\Accounting\Models\Payment as PaymentModel;
use App\Modules\Accounting\Services\PaymentService;
use App\Modules\Students\Models\Student;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;

/**
 * Student picker and official receipt fields shared by the cashier pages under Payment (Installment Fees, Other
 * School Fees): OR no., date, received from, paid by (cash / check / card) with the check or card details.
 * The page keeps its form state in $data.
 */
trait TakesOfficialReceipt
{
    public ?int $lastPaymentId = null;

    /** @var array<string, mixed> */
    private array $memo = [];

    public function student(): ?Student
    {
        $id = $this->data['student_id'] ?? null;

        return $this->memo["student:{$id}"] ??= $id ? Student::query()->find($id) : null;
    }

    /** @return array<string, mixed> empty receipt fields with the next OR no. */
    protected function blankReceipt(): array
    {
        return [
            'or_no' => app(PaymentService::class)->nextOrNo(),
            'paid_on' => today()->toDateString(),
            'method' => PaymentMethod::Cash->value,
            'payer' => $this->student()?->full_name,
            'check_no' => null,
            'bank' => null,
            'check_date' => null,
            'reference_no' => null,
            'remarks' => null,
        ];
    }

    protected function paymentMethod(Get $get): ?PaymentMethod
    {
        $value = $get('method');

        return $value instanceof PaymentMethod ? $value : PaymentMethod::tryFrom((string) $value);
    }

    /** @param  \Closure(): void  $afterPicked */
    protected function studentField(\Closure $afterPicked): Select
    {
        return Select::make('student_id')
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
            ->afterStateUpdated(function () use ($afterPicked) {
                $this->memo = [];
                $this->data = [...$this->data, ...$this->blankReceipt()];
                $afterPicked();
            });
    }

    /** @return array<int, Field> */
    protected function receiptFields(): array
    {
        $isCheck = fn (Get $get) => $this->paymentMethod($get) === PaymentMethod::Check;
        $isCard = fn (Get $get) => $this->paymentMethod($get) === PaymentMethod::Card;

        return [
            TextInput::make('or_no')->label('OR no.')->required()->maxLength(30),
            DatePicker::make('paid_on')->label('Date')->required()->maxDate(today()),
            TextInput::make('payer')->label('Received from')->maxLength(255),
            Select::make('method')->label('Paid by')->options(PaymentMethod::class)->required()->live(),
            TextInput::make('check_no')->label('Check no.')->maxLength(50)->visible($isCheck)->required($isCheck),
            TextInput::make('bank')->maxLength(100)->visible($isCheck)->required($isCheck),
            DatePicker::make('check_date')->label('Check date')->visible($isCheck),
            TextInput::make('reference_no')->label('Approval / reference no.')->maxLength(100)->visible($isCard)->required($isCard),
        ];
    }

    protected function printLastAction(): Action
    {
        return Action::make('printLast')
            ->label(fn () => 'Print OR '.PaymentModel::query()->whereKey($this->lastPaymentId)->value('or_no'))
            ->icon(Heroicon::OutlinedPrinter)
            ->color('gray')
            ->visible(fn () => $this->lastPaymentId !== null)
            ->url(fn () => route('fees-documents.receipt', $this->lastPaymentId), shouldOpenInNewTab: true);
    }
}
