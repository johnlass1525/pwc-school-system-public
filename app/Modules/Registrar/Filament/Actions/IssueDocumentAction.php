<?php

namespace App\Modules\Registrar\Filament\Actions;

use App\Modules\Registrar\Enums\DocumentType;
use App\Modules\Registrar\Models\DocumentIssuance;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Services\DocumentService;
use App\Modules\Students\Models\Student;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

/**
 * "Issue <document>" button: asks for the purpose, logs the issuance with a control number,
 * then opens the PDF in a new tab (with a link in the notification in case pop-ups are blocked).
 */
class IssueDocumentAction
{
    /**
     * @param  Closure(): Student  $student
     * @param  (Closure(): ?Enrollment)|null  $enrollment
     */
    public static function make(DocumentType $type, Closure $student, ?Closure $enrollment = null): Action
    {
        return Action::make("issue_{$type->value}")
            ->label($type->getLabel())
            ->icon(Heroicon::OutlinedDocumentText)
            ->visible(fn () => auth()->user()->can('create', DocumentIssuance::class))
            ->modalHeading("Issue {$type->getLabel()}")
            ->modalDescription('A control number is assigned and the release is logged under Registrar → Issued documents.')
            ->modalSubmitActionLabel('Issue and print')
            ->schema([
                TextInput::make('purpose')
                    ->placeholder('e.g. scholarship application, transfer, employment')
                    ->maxLength(255),
            ])
            ->action(function (array $data, Component $livewire) use ($type, $student, $enrollment) {
                try {
                    $issuance = app(DocumentService::class)->issue(
                        $type, $student(), $enrollment ? $enrollment() : null, $data['purpose'] ?? null, auth()->user(),
                    );
                } catch (ValidationException $e) {
                    Notification::make()->danger()->title('Cannot issue document')
                        ->body(collect($e->errors())->flatten()->first())->send();

                    return;
                }

                $url = route('documents.issuance', $issuance);
                $livewire->js('window.open('.json_encode($url).', "_blank")');

                Notification::make()->success()
                    ->title("{$type->getLabel()} issued")
                    ->body("Control no. {$issuance->control_no}")
                    ->actions([Action::make('open')->label('Open PDF')->url($url, shouldOpenInNewTab: true)])
                    ->persistent()
                    ->send();
            });
    }
}
