<?php

namespace App\Modules\Payroll\Filament\Pages;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\HR\Models\Employee;
use App\Modules\Payroll\Models\PayItem;
use App\Modules\Payroll\Services\LoanReportService;
use App\Support\Filament\InSidebarSection;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/** Payroll > Loan Balances: every loan of the personnel with its balance and the history of its deductions. */
class LoanBalances extends Page
{
    use InSidebarSection;

    protected static string|UnitEnum|null $navigationGroup = 'Payroll';

    protected static ?string $navigationParentItem = 'Reports';

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Loan Balances';

    protected static ?string $title = 'Loan Balances';

    protected static ?string $slug = 'payroll/loan-balances';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class) && (bool) auth()->user()?->can('payroll.view');
    }

    public function mount(): void
    {
        $this->form->fill(['employee_id' => null, 'status' => 'all', 'history' => true]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Grid::make(3)->schema([
                Select::make('employee_id')->label('Employee')->placeholder('All personnel')->searchable()->live()
                    ->options(fn () => Employee::query()->whereIn('id', PayItem::query()->withTrashed()->whereNotNull('loan_amount')->select('employee_id'))
                        ->orderBy('last_name')->orderBy('first_name')->get()
                        ->mapWithKeys(fn (Employee $e) => [$e->id => "{$e->employee_no} · {$e->full_name}"])->all()),
                Select::make('status')->options(LoanReportService::STATUSES)->required()->live()->selectablePlaceholder(false),
                Toggle::make('history')->label('Show history')->live()->inline(false),
            ]),
        ]);
    }

    /** @return array{employee_id: int|null, status: string, history: bool} */
    public function filters(): array
    {
        $status = (string) ($this->data['status'] ?? 'all');

        return [
            'employee_id' => filled($this->data['employee_id'] ?? null) ? (int) $this->data['employee_id'] : null,
            'status' => array_key_exists($status, LoanReportService::STATUSES) ? $status : 'all',
            'history' => (bool) ($this->data['history'] ?? true),
        ];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedSchema::make('form'),
            Actions::make([
                Action::make('print')->label('Print')->icon(Heroicon::OutlinedPrinter)->color('gray')
                    ->url(fn () => route('payroll-documents.loans', array_filter([...$this->filters(), 'history' => (int) $this->filters()['history']], fn ($v) => $v !== null)), shouldOpenInNewTab: true),
            ]),
            View::make('payroll::loan-balances')->viewData(fn () => [
                'report' => app(LoanReportService::class)->report($this->filters()['employee_id'], $this->filters()['status']),
                'history' => $this->filters()['history'],
            ]),
        ]);
    }
}
