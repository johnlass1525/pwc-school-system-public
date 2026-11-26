<?php

namespace App\Modules\Registrar\Filament\StudentPages;

use App\Modules\Registrar\Services\ChecklistService;
use App\Modules\Students\Filament\Resources\Students\StudentResource;
use App\Modules\Students\Models\Student;
use Filament\Actions\Action;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Support\Icons\Heroicon;

/**
 * Curriculum checklist / evaluation of one student (Students → student → Curriculum checklist).
 * Lives in the Registrar module but is registered as a page of the Student resource.
 *
 * @property Student $record
 */
class StudentChecklist extends Page
{
    use InteractsWithRecord;

    protected static string $resource = StudentResource::class;

    protected string $view = 'registrar::filament.student-checklist';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);

        abort_unless(auth()->user()->can('registrar.view'), 403);
    }

    public function getTitle(): string
    {
        return 'Curriculum checklist';
    }

    public function getSubheading(): ?string
    {
        return "{$this->record->full_name} ({$this->record->student_no})";
    }

    public function getBreadcrumbs(): array
    {
        return [
            StudentResource::getUrl('index') => 'Students',
            StudentResource::getUrl('view', ['record' => $this->record]) => $this->record->full_name,
            'Curriculum checklist',
        ];
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        return app(ChecklistService::class)->build($this->record);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('print')
                ->label('Print checklist')
                ->icon(Heroicon::OutlinedPrinter)
                ->visible(fn () => $this->record->curriculum_id !== null)
                ->url(fn () => route('documents.checklist', $this->record), shouldOpenInNewTab: true),
        ];
    }
}
