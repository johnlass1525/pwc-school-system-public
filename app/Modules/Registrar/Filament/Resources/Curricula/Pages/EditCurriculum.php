<?php

namespace App\Modules\Registrar\Filament\Resources\Curricula\Pages;

use App\Modules\Registrar\Filament\Resources\Curricula\CurriculumResource;
use App\Modules\Registrar\Models\Curriculum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;

/**
 * Curriculum details plus the subject builder (Subjects table below, by year and term).
 *
 * @property Curriculum $record
 */
class EditCurriculum extends EditRecord
{
    protected static string $resource = CurriculumResource::class;

    public function getTitle(): string
    {
        return "Build {$this->record->name}";
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        [$from, $to] = array_pad(explode('-', (string) ($data['effective_school_year'] ?? '')), 2, null);
        $data['year_from'] = $from ?: null;
        $data['year_to'] = $to ?: null;

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return CurriculumResource::prepareForSave($data, $this->record);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('view')
                ->label('View prospectus')
                ->icon(Heroicon::OutlinedEye)
                ->color('gray')
                ->url(fn () => CurriculumResource::getUrl('view', ['record' => $this->record])),
            DeleteAction::make()
                ->hidden(fn (Curriculum $record) => $record->students()->exists() || $record->trashed())
                ->modalDescription('Only curricula without students can be deleted. To retire one, turn off "Open to new students".'),
            RestoreAction::make(),
        ];
    }

    /** Stay on the builder after saving the details. */
    protected function getRedirectUrl(): ?string
    {
        return null;
    }
}
