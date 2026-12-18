<?php

namespace App\Modules\Students\Filament\Resources\Students\Pages;

use App\Modules\Students\Filament\Resources\Students\StudentResource;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Services\StudentPortalAccounts;
use App\Modules\Students\Services\StudentService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

class CreateStudent extends CreateRecord
{
    protected static string $resource = StudentResource::class;

    protected static ?string $title = 'Registration';

    protected ?string $setupToken = null;

    protected function handleRecordCreation(array $data): Model
    {
        $this->setupToken = StudentPortalAccounts::newSetupToken();

        return app(StudentService::class)->register(
            Arr::except($data, ['guardians']),
            array_values($data['guardians'] ?? []),
            $this->setupToken,
        );
    }

    protected function getCreatedNotification(): ?Notification
    {
        $notification = parent::getCreatedNotification();
        if ($this->record instanceof Student && $this->setupToken !== null) {
            $notification?->persistent()->body('Share the private setup link directly with the student.')
                ->actions([Action::make('setupLink')->label('Student Portal setup link')
                    ->url(StudentPortalAccounts::setupLink($this->record, $this->setupToken), shouldOpenInNewTab: true)]);
        }

        return $notification;
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return "Student registered with temporary ID {$this->record->student_no}";
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('view', ['record' => $this->record]);
    }
}
