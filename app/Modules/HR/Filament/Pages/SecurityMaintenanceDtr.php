<?php

namespace App\Modules\HR\Filament\Pages;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\HR\Enums\SecurityMaintenanceType;
use App\Modules\HR\Filament\Resources\Employees\EmployeeResource;
use App\Modules\HR\Filament\Resources\Employees\SecurityMaintenanceResource;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

class SecurityMaintenanceDtr extends Page
{
    protected static string|\UnitEnum|null $navigationGroup = SecurityMaintenanceResource::GROUP;

    protected static ?string $title = 'DTR Generator';

    protected static ?int $navigationSort = 30;

    public string $designation = 'guard';

    public int|string|null $employeeId = null;

    public ?string $month = null;

    public int|string $cutoff = 1;

    public ?string $approvedBy = null;

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class) && EmployeeResource::canViewAny()
            && (bool) auth()->user()?->can('hr.attendance');
    }

    public function mount(): void
    {
        $this->month = today()->format('Y-m');
        $this->cutoff = today()->day <= 15 ? 1 : 2;
    }

    public function hydrate(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('DTR filters')->columns(2)->schema([
                Select::make('designation')->options(SecurityMaintenanceType::class)->required()->live()
                    ->afterStateUpdated(fn (Set $set) => $set('employeeId', null)),
                EmployeeResource::employeePicker('employeeId', includeArchived: true,
                    modifyQueryUsing: fn ($query) => $query->where('security_maintenance_type', $this->designation), forEditing: false)
                    ->label('Employee')->placeholder('Everyone in this designation'),
                TextInput::make('month')->type('month')->required()->live(),
                Select::make('cutoff')->label('Cut-off')->options([1 => '1st to 15th', 2 => '16th to end of month'])->required()->live(),
                TextInput::make('approvedBy')->label('Approved by')->maxLength(160)->live(),
            ])->footerActions([
                Action::make('generate')->label('Generate DTR')
                    ->url(fn (): string => route('documents.security-maintenance-dtr', array_filter([
                        'designation' => $this->designation,
                        'employee_id' => $this->employeeId,
                        'month' => $this->month,
                        'cutoff' => $this->cutoff,
                        'approved_by' => $this->approvedBy,
                    ])))->openUrlInNewTab(),
            ]),
        ]);
    }
}
