<?php

namespace App\Modules\HR\Filament\Pages;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\HR\Filament\Resources\Employees\EmployeeResource;
use App\Modules\HR\Models\Employee;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Pages\Page;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Livewire;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;

abstract class EmployeeHistoryPage extends Page
{
    protected static bool $shouldRegisterNavigation = false;

    #[Url(as: 'employee', history: true)]
    public int|string|null $employeeId = null;

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class) && EmployeeResource::canSeeSensitive();
    }

    #[Computed]
    public function employee(): ?Employee
    {
        if (! ctype_digit((string) $this->employeeId)) {
            return null;
        }

        $employee = Employee::withTrashed()->with(['department', 'position'])->find($this->employeeId);

        return $employee !== null && EmployeeResource::canView($employee) ? $employee : null;
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->schema([
                $this->employeePicker()->afterStateUpdated(fn () => $this->employeeChanged()),
            ]),
            Section::make('Employee profile')->visible(fn (): bool => $this->employee !== null)
                ->headerActions([
                    Action::make('personalData')->label('Personal Data')
                        ->visible(fn (): bool => EmployeeResource::canAccess())
                        ->url(fn (): ?string => $this->employee === null ? null : EmployeeResource::getUrl('view', ['record' => $this->employee])),
                ])
                ->columns(['default' => 1, 'sm' => 2, 'xl' => 4])
                ->schema([
                    ImageEntry::make('photo_path')->label('Profile photo')->disk('public')->circular()->imageSize(72)
                        ->state(fn (): ?string => $this->employee?->photo_path)->placeholder('No photo'),
                    TextEntry::make('full_name')->label('Employee name')->state(fn (): ?string => $this->employee?->full_name),
                    TextEntry::make('employee_no')->label('Employee ID')->state(fn (): ?string => $this->employee?->employee_no),
                    TextEntry::make('position')->label('Current position')->state(fn (): ?string => $this->employee?->position?->title)->placeholder('-'),
                    TextEntry::make('department')->label('Office / department')->state(fn (): ?string => $this->employee?->department?->name)->placeholder('-'),
                    TextEntry::make('date_hired')->label('Date hired')->state(fn () => $this->employee?->date_hired)->date('M j, Y'),
                    TextEntry::make('length_of_service')->state(fn (): ?string => $this->employee?->length_of_service)->placeholder('-'),
                ]),
            Group::make(fn (): array => $this->records())->visible(fn (): bool => $this->employee !== null),
        ]);
    }

    /** @return list<Component> */
    abstract protected function records(): array;

    protected function employeePicker(): Select
    {
        return EmployeeResource::employeePicker('employeeId', includeArchived: true);
    }

    protected function employeeChanged(): void
    {
        unset($this->employee);
    }

    /** @param class-string<RelationManager> $manager */
    protected function recordsTable(string $manager): Livewire
    {
        return Livewire::make($manager, fn (): array => ['ownerRecord' => $this->employee, 'pageClass' => static::class])
            ->key(class_basename($manager).'-'.$this->employeeId);
    }
}
