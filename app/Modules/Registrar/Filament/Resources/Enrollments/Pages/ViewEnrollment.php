<?php

namespace App\Modules\Registrar\Filament\Resources\Enrollments\Pages;

use App\Modules\Registrar\Enums\DocumentType;
use App\Modules\Registrar\Enums\EnrollmentStatus;
use App\Modules\Registrar\Filament\Actions\IssueDocumentAction;
use App\Modules\Registrar\Filament\Resources\Enrollments\EnrollmentResource;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\Section;
use App\Modules\Registrar\Services\EnrollmentService;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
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
            ActionGroup::make([
                Action::make('reportCard')
                    ->label(fn () => $this->record->gradeLevel->department->usesPointScale() ? 'Grade slip' : 'Report card')
                    ->icon(Heroicon::OutlinedPrinter)
                    ->visible(fn () => auth()->user()->can('registrar.grades') || auth()->user()->can('registrar.documents'))
                    ->url(fn () => route('documents.report-card', $this->record), shouldOpenInNewTab: true),
                Action::make('sf9')
                    ->label('SF9 (DepEd report card)')
                    ->icon(Heroicon::OutlinedDocumentText)
                    ->visible(fn () => ! $this->record->gradeLevel->department->usesPointScale()
                        && (auth()->user()->can('registrar.grades') || auth()->user()->can('registrar.documents')))
                    ->url(fn () => route('documents.sf9', $this->record), shouldOpenInNewTab: true),
                IssueDocumentAction::make(DocumentType::EnrollmentCertificate, fn () => $this->record->student, fn () => $this->record)
                    ->hidden(fn () => $this->record->status !== EnrollmentStatus::Enrolled),
            ])
                ->label('Print')
                ->icon(Heroicon::OutlinedPrinter)
                ->button()
                ->color('gray'),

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
                        // A block-section load (Senior High / College) keeps a section.
                        ->required(fn () => config('curriculum.block_requires_section')
                            && $this->record->load_type === \App\Modules\Registrar\Enums\LoadType::Block
                            && (bool) $this->record->gradeLevel?->department->requiresProgram())
                        ->options(fn () => Section::query()
                            ->where('school_year_id', $this->record->term->school_year_id)
                            ->where('grade_level_id', $this->record->grade_level_id)
                            ->where(fn (Builder $q) => $q->whereNull('program_id')->orWhere('program_id', $this->record->program_id))
                            // Senior High / College: block sections for a block load, non-block for irregular students.
                            ->when((bool) $this->record->gradeLevel?->department->requiresProgram(),
                                fn (Builder $q) => $q->where('is_block', $this->record->load_type !== \App\Modules\Registrar\Enums\LoadType::Irregular))
                            // College: Regular or Evening sections, as the enrollment's curriculum.
                            ->forClassOf($this->record->curriculum)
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
