<?php

namespace App\Modules\HR\Filament\Pages;

use App\Modules\HR\Enums\PersonnelScreen;
use App\Modules\HR\Filament\Resources\Employees\EmployeeResource;
use App\Modules\HR\Models\Employee;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class PersonnelBatchPrint extends Page
{
    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = '201 File (Batch Print)';

    /** @var array<int, int|string> */
    public array $employeeIds = [];

    public static function canAccess(): bool
    {
        return PersonnelMaintenance::canAccessScreen(PersonnelScreen::BatchPrint);
    }

    public function hydrate(): void
    {
        abort_unless(self::canAccess(), 403);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Employees')->schema([
                EmployeeResource::employeePicker('employeeIds', includeArchived: true, forEditing: false)
                    ->label('Select employees')->multiple()
                    ->getOptionLabelsUsing(fn (array $values): array => Employee::withTrashed()->whereKey($values)->get()
                        ->filter(fn (Employee $employee): bool => EmployeeResource::canView($employee))
                        ->mapWithKeys(fn (Employee $employee): array => [
                            $employee->id => $employee->employee_no.' - '.$employee->full_name.($employee->trashed() ? ' (archived)' : ''),
                        ])->all()),
            ])->footerActions([
                Action::make('printBatch')->label('Print selected 201 files')->icon(Heroicon::OutlinedPrinter)
                    ->disabled(fn (): bool => $this->employeeIds === [])
                    ->url(fn (): string => route('documents.employee-201-batch', ['employees' => array_values($this->employeeIds)]))
                    ->openUrlInNewTab(),
            ]),
        ]);
    }
}
