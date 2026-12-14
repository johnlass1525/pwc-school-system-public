<?php

namespace App\Modules\Payroll\Filament\Resources\PayrollRuns\RelationManagers;

use App\Modules\Payroll\Filament\Resources\PayrollRuns\PayrollRunResource;
use App\Modules\Payroll\Models\PayItem;
use App\Modules\Payroll\Models\PayrollLine;
use App\Modules\Payroll\Models\PayrollRun;
use App\Modules\Payroll\Services\PayrollService;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/** The payroll register: each employee's pay in the run. */
class LinesRelationManager extends RelationManager
{
    protected static string $relationship = 'lines';

    protected static ?string $title = 'Payroll register';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return true;
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        $money = fn (string $column, string $label) => TextColumn::make($column)->label($label)->numeric(2)->alignEnd()
            ->summarize(Sum::make()->numeric(2)->label(''));

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('employee')
                ->join('employees', 'employees.id', '=', 'payroll_lines.employee_id')
                ->orderBy('employees.last_name')->orderBy('employees.first_name')->select('payroll_lines.*'))
            ->paginated([25, 50, 100])
            ->columns([
                TextColumn::make('employee.employee_no')->label('Emp. no.'),
                TextColumn::make('employee.full_name')->label('Employee')
                    ->description(fn (PayrollLine $l) => ucfirst($l->pay_basis).' ₱'.number_format((float) $l->rate, 2)),
                $money('basic', 'Basic')->label(fn () => $this->run()->isThirteenthMonth() ? '13th month pay' : 'Basic')
                    ->description(fn (PayrollLine $l) => $this->run()->isThirteenthMonth()
                        ? '1/12 of ₱'.number_format((float) ($l->details['thirteenth_month']['basic_earned'] ?? 0), 2)
                            .(($l->details['thirteenth_month']['projected'] ?? 0) > 0 ? ' (₱'.number_format((float) $l->details['thirteenth_month']['projected'], 2).' projected)' : '')
                        : null),
                $money('absence_deduction', 'Late / absences')->visible(fn () => ! $this->run()->isThirteenthMonth()),
                $money('earnings', 'Allowances'),
                $money('gross', 'Gross'),
                $money('sss_ee', 'SSS')->visible(fn () => ! $this->run()->isThirteenthMonth()),
                $money('philhealth_ee', 'PhilHealth')->visible(fn () => ! $this->run()->isThirteenthMonth()),
                $money('pagibig_ee', 'Pag-IBIG')->visible(fn () => ! $this->run()->isThirteenthMonth()),
                $money('peraa_ee', 'PERAA')->toggleable()->visible(fn () => ! $this->run()->isThirteenthMonth()),
                $money('withholding_tax', 'Tax'),
                $money('other_deductions', 'Other ded.'),
                $money('net', 'Net pay')->weight('bold')->color(fn ($state) => (float) $state < 0 ? 'danger' : null),
            ])
            ->recordActions([
                Action::make('adjust')->label('Adjust')->icon(Heroicon::OutlinedPencilSquare)
                    ->visible(fn () => ! $this->run()->isPosted() && PayrollRunResource::canManage())
                    ->modalHeading(fn (PayrollLine $l) => 'One-off pay items: '.$l->employee->full_name)
                    ->fillForm(fn (PayrollLine $l) => ['items' => $l->adjustments ?? []])
                    ->schema([
                        Repeater::make('items')->hiddenLabel()->defaultItems(0)->addActionLabel('Add item')->columns(4)->schema([
                            Select::make('kind')->options(PayItem::KINDS)->required()->default('earning'),
                            TextInput::make('name')->required()->maxLength(150)->placeholder('Overload pay, cash advance'),
                            TextInput::make('amount')->required()->numeric()->minValue(0.01)->prefix('₱'),
                            Toggle::make('taxable')->default(true)->inline(false),
                        ]),
                    ])
                    ->action(function (PayrollLine $record, array $data) {
                        try {
                            app(PayrollService::class)->adjust($record, $data['items'] ?? []);
                            Notification::make()->success()->title('Pay recomputed')->send();
                        } catch (ValidationException $e) {
                            Notification::make()->danger()->title('Not saved')->body(collect($e->errors())->flatten()->first())->send();
                        }
                    }),
                Action::make('payslip')->label('Payslip')->icon(Heroicon::OutlinedDocumentText)->color('gray')
                    ->url(fn (PayrollLine $l) => route('payroll-documents.payslip', $l), shouldOpenInNewTab: true),
            ])
            ->emptyStateHeading('No employees')
            ->emptyStateDescription('No employee has a contract in force in this period.');
    }

    private function run(): PayrollRun
    {
        /** @var PayrollRun */
        return $this->getOwnerRecord();
    }
}
