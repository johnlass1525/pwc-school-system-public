<?php

namespace App\Modules\Payroll\Filament\Pages;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Payroll\Models\PayrollRun;
use App\Support\Filament\InSidebarSection;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use UnitEnum;

/**
 * Payroll > Reports > Payroll Register and Payslips: pick a payroll run (cut-off or 13th month pay) and print its
 * register or payslips, or download its bank file once posted (the same printouts as on the run page).
 */
class PayrollRunReports extends Page
{
    use InSidebarSection;

    protected static string|UnitEnum|null $navigationGroup = 'Payroll';

    protected static ?string $navigationParentItem = 'Reports';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Payroll Register and Payslips';

    protected static ?string $title = 'Payroll Register and Payslips';

    protected static ?string $slug = 'payroll/run-reports';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class) && (bool) auth()->user()?->can('payroll.view');
    }

    public function mount(): void
    {
        $this->form->fill(['run_id' => self::runs()->first()?->id]);
    }

    /** @return Collection<int, PayrollRun> newest period first */
    private static function runs(): Collection
    {
        return PayrollRun::query()->orderByDesc('period_year')->orderByDesc('period_month')->orderByDesc('cutoff')->get();
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Select::make('run_id')->label('Payroll')->required()->searchable()->live()
                ->options(fn () => self::runs()->mapWithKeys(fn (PayrollRun $run) => [$run->id => "{$run->label} · ".ucfirst($run->status)])->all()),
        ]);
    }

    public function run(): ?PayrollRun
    {
        return filled($this->data['run_id'] ?? null) ? PayrollRun::query()->find($this->data['run_id']) : null;
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedSchema::make('form'),
            Actions::make([
                Action::make('register')->label('Print payroll register')->icon(Heroicon::OutlinedPrinter)
                    ->url(fn () => $this->run() ? route('payroll-documents.register', $this->run()) : null, shouldOpenInNewTab: true)
                    ->disabled(fn () => ! $this->run()),
                Action::make('payslips')->label('Print payslips')->icon(Heroicon::OutlinedPrinter)->color('gray')
                    ->url(fn () => $this->run() ? route('payroll-documents.payslips', $this->run()) : null, shouldOpenInNewTab: true)
                    ->disabled(fn () => ! $this->run()),
                Action::make('bankExcel')->label('Bank file (Excel)')->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
                    ->url(fn () => $this->run() ? route('payroll-documents.bank-file', $this->run()) : null)
                    ->visible(fn () => (bool) $this->run()?->isPosted()),
                Action::make('bankCsv')->label('Bank file (CSV)')->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
                    ->url(fn () => $this->run() ? route('payroll-documents.bank-file', [$this->run(), 'format' => 'csv']) : null)
                    ->visible(fn () => (bool) $this->run()?->isPosted()),
            ]),
            Text::make(fn () => $this->run()?->isPosted() === false ? 'Draft payroll: the bank file is available once the payroll is posted.' : '')
                ->color('gray'),
        ]);
    }
}
