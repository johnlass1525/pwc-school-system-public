<?php

namespace App\Modules\HR\Filament\Resources\Employees\Pages;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\HR\Enums\EmploymentStatus;
use App\Modules\HR\Filament\Pages\PreviousEmploymentRecord;
use App\Modules\HR\Filament\Pages\SecurityMaintenanceFiles;
use App\Modules\HR\Filament\Pages\ServiceRecordAndEducation;
use App\Modules\HR\Filament\Resources\Employees\EmployeeResource;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Services\EmployeeService;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Component;
use Filament\Support\Components\Attributes\Unexposed;
use Filament\Support\Icons\Heroicon;

/** @property Employee $record */
class ViewEmployee extends ViewRecord
{
    protected static string $resource = EmployeeResource::class;

    public function getTitle(): string
    {
        return $this->record->full_name;
    }

    #[Unexposed]
    public function getRelationManagersContentComponent(): Component
    {
        return parent::getRelationManagersContentComponent()->id('employee-contracts');
    }

    protected function getHeaderActions(): array
    {
        return [
            ActionGroup::make([
                Action::make('previousEmployment')->label('Previous Employment Record')->icon(Heroicon::OutlinedBriefcase)
                    ->visible(fn (): bool => PreviousEmploymentRecord::canAccess())
                    ->url(fn (): string => PreviousEmploymentRecord::getUrl(['employee' => $this->record->getKey()])),
                Action::make('serviceAndEducation')->label('Service Record and Education')->icon(Heroicon::OutlinedAcademicCap)
                    ->visible(fn (): bool => ServiceRecordAndEducation::canAccess())
                    ->url(fn (): string => ServiceRecordAndEducation::getUrl(['employee' => $this->record->getKey()])),
            ])->label('Employee history')->icon(Heroicon::OutlinedClipboardDocumentList)->button()
                ->visible(fn (): bool => PreviousEmploymentRecord::canAccess() || ServiceRecordAndEducation::canAccess()),
            Action::make('print201File')
                ->label('Print 201 File')
                ->icon(Heroicon::OutlinedPrinter)
                ->authorize('viewSensitive')
                ->visible(fn (): bool => PageAccess::allows(EmployeeResource::class)
                    || ($this->record->security_maintenance_type !== null && SecurityMaintenanceFiles::canAccess()))
                ->url(fn (): string => route('documents.employee-201', $this->record), shouldOpenInNewTab: true),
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
