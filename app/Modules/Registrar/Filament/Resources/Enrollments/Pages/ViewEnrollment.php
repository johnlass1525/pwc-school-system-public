<?php

namespace App\Modules\Registrar\Filament\Resources\Enrollments\Pages;

use App\Modules\Registrar\Enums\EnrollmentStatus;
use App\Modules\Registrar\Filament\Resources\Enrollments\EnrollmentResource;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\Section;
use App\Modules\Registrar\Services\EnrollmentService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

/** @property Enrollment $record */
class ViewEnrollment extends ViewRecord
{
    protected static string $resource = EnrollmentResource::class;

    public function getTitle(): string
    {
        return "{$this->record->student->full_name} - {$this->record->term->name}";
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('changeSection')
                ->label('Change section')
                ->icon(Heroicon::OutlinedArrowsRightLeft)
                ->authorize('update')
                ->visible(fn () => $this->record->status === EnrollmentStatus::Enrolled)
                ->fillForm(fn () => ['section_id' => $this->record->section_id])
                ->schema([
                    Select::make('section_id')
                        ->label('Section')
                        ->placeholder('Not assigned')
                        ->options(fn () => Section::query()
                            ->where('school_year_id', $this->record->term->school_year_id)
                            ->where('grade_level_id', $this->record->grade_level_id)
                            ->where(fn (Builder $q) => $q->whereNull('program_id')->orWhere('program_id', $this->record->program_id))
                            ->pluck('name', 'id')),
                ])
                ->action(function (array $data) {
                    $section = $data['section_id'] ? Section::find($data['section_id']) : null;
                    if ($section && $section->id !== $this->record->section_id && $section->enrolledCount($this->record->term) >= $section->capacity) {
                        Notification::make()->danger()->title("Section {$section->name} is full")->send();

                        return;
                    }
                    $this->record->update(['section_id' => $section?->id]);
                    Notification::make()->success()->title('Section updated')->send();
                }),

            Action::make('withdraw')
                ->label('Withdraw')
                ->color('danger')
                ->icon(Heroicon::OutlinedArrowLeftStartOnRectangle)
                ->authorize('update')
                ->visible(fn () => $this->record->status === EnrollmentStatus::Enrolled)
                ->requiresConfirmation()
                ->modalDescription('The student stays on record with status Withdrawn. Grades already encoded are kept.')
                ->schema([
                    TextInput::make('reason')->required()->maxLength(255),
                ])
                ->action(function (array $data) {
                    app(EnrollmentService::class)->withdraw($this->record, $data['reason']);
                    Notification::make()->success()->title('Enrollment withdrawn')->send();
                }),
        ];
    }
}
