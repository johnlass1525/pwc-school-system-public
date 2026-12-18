<?php

namespace App\Modules\HR\Filament\Pages;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\HR\Filament\Resources\Employees\EmployeeResource;
use App\Modules\HR\Filament\Resources\Employees\SecurityMaintenanceResource;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Services\EmployeeDocumentService;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Livewire\Attributes\Computed;

class SecurityMaintenanceFiles extends Page
{
    protected static string|\UnitEnum|null $navigationGroup = SecurityMaintenanceResource::GROUP;

    protected static ?string $title = '201 File';

    protected static ?int $navigationSort = 20;

    public int|string|null $employeeId = null;

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class) && EmployeeResource::canViewAny()
            && EmployeeResource::canSeeSensitive();
    }

    public function hydrate(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    #[Computed]
    public function employee(): ?Employee
    {
        return SecurityMaintenanceResource::getRecordRouteBindingEloquentQuery()->find($this->employeeId);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->schema([
                EmployeeResource::employeePicker('employeeId', includeArchived: true,
                    modifyQueryUsing: fn ($query) => $query->whereNotNull('security_maintenance_type'), forEditing: false)
                    ->afterStateUpdated(function (): void {
                        unset($this->employee);
                    }),
            ])->footerActions([
                Action::make('print201')->label('Print 201 File')
                    ->visible(fn (): bool => $this->employee !== null)
                    ->url(fn (): ?string => $this->employee ? route('documents.employee-201', $this->employee) : null)
                    ->openUrlInNewTab(),
            ]),
            View::make('hr::documents.employee-file-preview')->visible(fn (): bool => $this->employee !== null)
                ->viewData(fn (): array => $this->employee
                    ? app(EmployeeDocumentService::class)->employeeFileData($this->employee, fullFile: true) : []),
        ]);
    }
}
