<?php

namespace App\Modules\HR\Filament\Resources\Employees\Pages;

use App\Modules\HR\Enums\EmploymentStatus;
use App\Modules\HR\Filament\Resources\Employees\EmployeeResource;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Services\EmployeeService;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

/** @property Employee $record */
class ViewEmployee extends ViewRecord
{
    protected static string $resource = EmployeeResource::class;

    public function getTitle(): string
    {
        return $this->record->full_name;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('separate')
                ->label('Record separation')
                ->icon(Heroicon::OutlinedArrowRightStartOnRectangle)
                ->color('danger')
                ->authorize('update')
                ->visible(fn () => $this->record->employment_status->isActive())
                ->modalDescription('Ends the current contract on the separation date and cancels pending leave after it.')
                ->schema([
                    Select::make('status')->label('Type')->required()->options([
                        EmploymentStatus::Resigned->value => 'Resigned',
                        EmploymentStatus::Terminated->value => 'Terminated',
                        EmploymentStatus::Retired->value => 'Retired',
                    ]),
                    DatePicker::make('date')->label('Last day')->required()->default(now()),
                    TextInput::make('reason')->maxLength(255),
                ])
                ->action(function (array $data) {
                    app(EmployeeService::class)->separate($this->record, EmploymentStatus::from($data['status']), $data['date'], $data['reason'] ?? null);
                    Notification::make()->success()->title('Separation recorded')->send();
                    $this->refreshFormData(['employment_status', 'date_separated']);
                }),
            EditAction::make(),
        ];
    }
}
