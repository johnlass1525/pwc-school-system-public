<?php

namespace App\Modules\Payroll\Filament\Resources\PayrollRuns\Pages;

use App\Modules\Payroll\Filament\Resources\PayrollRuns\PayrollRunResource;
use App\Modules\Payroll\Models\PayrollRun;
use App\Modules\Payroll\Services\PayrollService;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;

class ListPayrollRuns extends ListRecords
{
    protected static string $resource = PayrollRunResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('generate')
                ->label('New payroll')
                ->icon(Heroicon::OutlinedPlus)
                ->visible(fn () => PayrollRunResource::canManage())
                ->modalDescription('Computes every employee with a contract in the period from their rate, the DTR (late, undertime, AWOL), approved leave, overtime and pay items. Consultants are paid in the consultant payroll. It stays a draft until posted.')
                ->schema([
                    Grid::make(3)->schema([
                        Select::make('month')->required()->default(now()->month)
                            ->options(collect(range(1, 12))->mapWithKeys(fn (int $m) => [$m => now()->startOfYear()->month($m)->format('F')])->all()),
                        TextInput::make('year')->required()->numeric()->minValue(2000)->maxValue(2100)->default(now()->year),
                        Select::make('cutoff')->label('Cut-off')->required()->default(now()->day > (int) config('payroll.first_cutoff_end', 15) ? 2 : 1)
                            ->options([1 => '1st (1st-15th)', 2 => '2nd (16th-end)']),
                    ]),
                    Toggle::make('dtr_deductions')->label('Deduct late, undertime, absences and leave without pay')->default(true)
                        ->helperText('Turn off to give everyone in this cut-off their full basic pay. Employees set to "No DTR deductions" in HR are never deducted.'),
                    Toggle::make('overtime_pay')->label('Pay overtime')->default(true)
                        ->helperText('Pays the approved overtime in Payroll > Overtime, for employees with overtime pay on in HR.'),
                ])
                ->action(function (array $data, Action $action) {
                    try {
                        $run = app(PayrollService::class)->generate((int) $data['year'], (int) $data['month'], (int) $data['cutoff'], auth()->user(),
                            (bool) ($data['dtr_deductions'] ?? true), (bool) ($data['overtime_pay'] ?? true));
                    } catch (ValidationException $e) {
                        Notification::make()->danger()->title('Not created')->body(collect($e->errors())->flatten()->first())->send();
                        $action->halt();
                    }
                    Notification::make()->success()->title('Payroll computed')->body($run->lines()->count().' employees.')->send();
                    $this->redirect(PayrollRunResource::getUrl('view', ['record' => $run]));
                }),
            Action::make('consultant_payroll')
                ->label('Consultant payroll')
                ->icon(Heroicon::OutlinedBriefcase)
                ->color('gray')
                ->visible(fn () => PayrollRunResource::canManage())
                ->modalDescription('Pays everyone whose contract in the period has the status Consultant: half their monthly salary each cut-off (prorated for days under contract), with no DTR deductions and no SSS, PhilHealth, Pag-IBIG or PERAA. Withholding tax uses the tax table; their Pay Items (loans, allowances) and approved overtime apply. It stays a draft until posted.')
                ->schema([
                    Grid::make(3)->schema([
                        Select::make('month')->required()->default(now()->month)
                            ->options(collect(range(1, 12))->mapWithKeys(fn (int $m) => [$m => now()->startOfYear()->month($m)->format('F')])->all()),
                        TextInput::make('year')->required()->numeric()->minValue(2000)->maxValue(2100)->default(now()->year),
                        Select::make('cutoff')->label('Cut-off')->required()->default(now()->day > (int) config('payroll.first_cutoff_end', 15) ? 2 : 1)
                            ->options([1 => '1st (1st-15th)', 2 => '2nd (16th-end)']),
                    ]),
                    Toggle::make('overtime_pay')->label('Pay overtime')->default(true)
                        ->helperText('Pays the approved overtime in Payroll > Overtime, for consultants with overtime pay on in HR.'),
                ])
                ->action(function (array $data, Action $action) {
                    try {
                        $run = app(PayrollService::class)->generate((int) $data['year'], (int) $data['month'], (int) $data['cutoff'], auth()->user(),
                            false, (bool) ($data['overtime_pay'] ?? true), 'consultants');
                    } catch (ValidationException $e) {
                        Notification::make()->danger()->title('Not created')->body(collect($e->errors())->flatten()->first())->send();
                        $action->halt();
                    }
                    Notification::make()->success()->title('Consultant payroll computed')->body($run->lines()->count().' consultants.')->send();
                    $this->redirect(PayrollRunResource::getUrl('view', ['record' => $run]));
                }),
            Action::make('thirteenth_month')
                ->label('13th month pay')
                ->icon(Heroicon::OutlinedGift)
                ->color('gray')
                ->visible(fn () => PayrollRunResource::canManage())
                ->modalDescription('Paid in two halves: 1/12 of the basic salary each employee earned in January to May (1st half) or June to December (2nd half), less late, undertime, absences and leave without pay, from the payroll. Cut-offs with no payroll yet are projected at the monthly rate for monthly-paid employees. The 2nd half is due on or before December 24; no SSS, PhilHealth or Pag-IBIG; tax-exempt up to the yearly limit in Payroll Setup.')
                ->schema([
                    Grid::make(3)->schema([
                        TextInput::make('year')->required()->numeric()->minValue(2000)->maxValue(2100)->default(now()->year)->live(onBlur: true)
                            ->afterStateUpdated(fn ($state, Get $get, Set $set) => $set('pay_date', PayrollRun::thirteenthMonthPayDate((int) $state, (int) $get('half')))),
                        Select::make('half')->label('Half')->required()->selectablePlaceholder(false)->live()
                            ->options(collect(PayrollRun::THIRTEENTH_MONTH_HALVES)->map(fn (array $half) => $half['label'])->all())
                            ->default(now()->month <= 6 ? 1 : 2)
                            ->afterStateUpdated(fn ($state, Get $get, Set $set) => $set('pay_date', PayrollRun::thirteenthMonthPayDate((int) $get('year'), (int) $state))),
                        DatePicker::make('pay_date')->label('Pay date')->required()->default(PayrollRun::thirteenthMonthPayDate(now()->year, now()->month <= 6 ? 1 : 2)),
                    ]),
                ])
                ->action(function (array $data, Action $action) {
                    try {
                        $run = app(PayrollService::class)->generateThirteenthMonth((int) $data['year'], (int) $data['half'], $data['pay_date'], auth()->user());
                    } catch (ValidationException $e) {
                        Notification::make()->danger()->title('Not created')->body(collect($e->errors())->flatten()->first())->send();
                        $action->halt();
                    }
                    Notification::make()->success()->title('13th month pay computed')->body($run->lines()->count().' employees.')->send();
                    $this->redirect(PayrollRunResource::getUrl('view', ['record' => $run]));
                }),
        ];
    }
}
