<?php

namespace App\Modules\Payroll\Filament\Resources\PayrollRuns\Pages;

use App\Modules\Payroll\Filament\Resources\PayrollRuns\PayrollRunResource;
use App\Modules\Payroll\Models\PayrollRun;
use App\Modules\Payroll\Services\BankFileService;
use App\Modules\Payroll\Services\PayrollService;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Validation\ValidationException;

/** A payroll run: totals on top, the register of employees below (LinesRelationManager), and the run's actions. */
class ViewPayrollRun extends ViewRecord
{
    protected static string $resource = PayrollRunResource::class;

    public function getTitle(): string|Htmlable
    {
        return 'Payroll: '.$this->run()->label;
    }

    public function getSubheading(): ?string
    {
        $run = $this->run();

        $status = $run->isPosted()
            ? 'Posted '.$run->posted_at?->format('M j, Y g:i A').' by '.($run->poster?->name ?? '-').($run->journalEntry ? " · {$run->journalEntry->entry_no}" : '')
            : 'Draft: recompute after DTR, leave or pay item changes; post when it is final.'.($run->remarks ? " ({$run->remarks})" : '');

        return $status.($run->isForConsultants() ? ' Consultants: salary without DTR deductions or contributions, less tax and Pay Items.'
            : (! $run->isThirteenthMonth() && ! $run->dtr_deductions ? ' No DTR deductions in this cut-off.' : ''))
            .(! $run->isThirteenthMonth() && ! $run->overtime_pay ? ' No overtime pay in this cut-off.' : '');
    }

    private function run(): PayrollRun
    {
        /** @var PayrollRun */
        return $this->getRecord();
    }

    public function infolist(Schema $schema): Schema
    {
        return $schema->components([
            View::make('payroll::run-totals')->viewData(fn () => ['run' => $this->run(), 'lines' => $this->run()->lines()->get()])->columnSpanFull(),
        ]);
    }

    protected function getHeaderActions(): array
    {
        $fail = fn (ValidationException $e) => Notification::make()->danger()->title('Not done')->body(collect($e->errors())->flatten()->first())->send();

        return [
            Action::make('recompute')->label('Recompute')->icon(Heroicon::OutlinedArrowPath)->color('gray')
                ->visible(fn () => ! $this->run()->isPosted() && PayrollRunResource::canManage())
                ->requiresConfirmation()->modalDescription('Computes every employee again from the current contracts, DTR, leave and pay items. One-off adjustments are kept.')
                ->schema(fn () => $this->run()->isThirteenthMonth() ? [] : [
                    ...($this->run()->isForConsultants() ? [] : [Toggle::make('dtr_deductions')->label('Deduct late, undertime, absences and leave without pay')
                        ->default(fn () => $this->run()->dtr_deductions)]),
                    Toggle::make('overtime_pay')->label('Pay overtime')->default(fn () => $this->run()->overtime_pay),
                ])
                ->action(function (array $data) use ($fail) {
                    try {
                        app(PayrollService::class)->recompute($this->run(), isset($data['dtr_deductions']) ? (bool) $data['dtr_deductions'] : null,
                            isset($data['overtime_pay']) ? (bool) $data['overtime_pay'] : null);
                        Notification::make()->success()->title('Payroll recomputed')->send();
                        $this->reloadPage();
                    } catch (ValidationException $e) {
                        $fail($e);
                    }
                }),
            Action::make('post')->label('Post payroll')->icon(Heroicon::OutlinedCheckBadge)
                ->visible(fn () => ! $this->run()->isPosted() && PayrollRunResource::canPost())
                ->requiresConfirmation()->modalDescription('Locks the payroll and posts it to the books (salaries, contributions, withholding tax, net pay payable), dated the pay date.')
                ->action(function () use ($fail) {
                    try {
                        app(PayrollService::class)->post($this->run(), auth()->user());
                        Notification::make()->success()->title('Payroll posted')->send();
                        $this->reloadPage();
                    } catch (ValidationException $e) {
                        $fail($e);
                    }
                }),
            Action::make('reopen')->label('Reopen')->icon(Heroicon::OutlinedLockOpen)->color('warning')
                ->visible(fn () => $this->run()->isPosted() && PayrollRunResource::canPost())
                ->schema([Textarea::make('reason')->required()->maxLength(200)])
                ->modalDescription('Reverses the books entry and makes the payroll a draft again.')
                ->action(function (array $data) use ($fail) {
                    try {
                        app(PayrollService::class)->reopen($this->run(), $data['reason'], auth()->user());
                        Notification::make()->success()->title('Payroll reopened')->send();
                        $this->reloadPage();
                    } catch (ValidationException $e) {
                        $fail($e);
                    }
                }),
            Action::make('bank_file')->label('Bank file')->icon(Heroicon::OutlinedBuildingLibrary)->color('gray')
                ->visible(fn () => $this->run()->isPosted())
                ->modalHeading('Bank payroll file')
                ->modalDescription(function () {
                    $file = app(BankFileService::class)->build($this->run());
                    $text = $file['credits']->count().' '.str('employee')->plural($file['credits']->count()).', ₱'.number_format($file['total'], 2).', to credit on '.$this->run()->pay_date->format('M j, Y').'.';
                    if ($file['excluded']->isNotEmpty()) {
                        $text .= ' Not included (pay by cash or cheque): '.$file['excluded']->map(fn ($e) => "{$e['name']} ({$e['reason']})")->join('; ').'.';
                    }

                    return $text.' Account numbers come from HR > Employees. The download is logged.';
                })
                ->schema([
                    Select::make('format')->label('File type')->required()->default('xlsx')->selectablePlaceholder(false)
                        ->options(['xlsx' => 'Excel (credits + summary sheet)', 'csv' => 'CSV (credits only, for upload)']),
                ])
                ->modalSubmitActionLabel('Download')
                ->action(fn (array $data) => $this->redirect(route('payroll-documents.bank-file', ['run' => $this->run(), 'format' => $data['format']]))),
            ActionGroup::make([
                Action::make('register')->label('Payroll register')->icon(Heroicon::OutlinedTableCells)
                    ->url(fn () => route('payroll-documents.register', $this->run()), shouldOpenInNewTab: true),
                Action::make('payslips')->label('All payslips')->icon(Heroicon::OutlinedDocumentDuplicate)
                    ->url(fn () => route('payroll-documents.payslips', $this->run()), shouldOpenInNewTab: true),
            ])->label('Print')->icon(Heroicon::OutlinedPrinter)->button()->color('gray'),
            Action::make('delete')->label('Delete')->icon(Heroicon::OutlinedTrash)->color('danger')
                ->visible(fn () => ! $this->run()->isPosted() && PayrollRunResource::canManage())
                ->requiresConfirmation()->modalDescription('Deletes this draft payroll and its computed pay.')
                ->action(function () use ($fail) {
                    try {
                        app(PayrollService::class)->delete($this->run());
                    } catch (ValidationException $e) {
                        $fail($e);

                        return;
                    }
                    Notification::make()->success()->title('Draft payroll deleted')->send();
                    $this->redirect(PayrollRunResource::getUrl());
                }),
        ];
    }

    /** Opens the run page again so the totals and the register below show the new figures. */
    private function reloadPage(): void
    {
        $this->redirect(PayrollRunResource::getUrl('view', ['record' => $this->run()]));
    }
}
