<?php

namespace App\Modules\Registrar\Filament\Pages\RegistrarReports;

use App\Modules\Registrar\Enums\DocumentType;
use App\Modules\Registrar\Services\DocumentService;
use App\Modules\Students\Models\Student;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;

/**
 * An "Issue TOR" action: issues the student's official transcript of records (numbered and listed under Issued
 * documents, like issuing it there) and opens the PDF. Needs registrar.documents.
 */
trait IssuesTranscripts
{
    /** @param  callable(mixed): Student  $student  the record's student */
    protected function issueTorAction(callable $student): Action
    {
        return Action::make('issueTor')->label('Issue TOR')->icon(Heroicon::OutlinedDocumentText)
            ->visible(fn () => (bool) auth()->user()?->can('registrar.documents'))
            ->modalHeading(fn ($record) => 'Issue the transcript of records of '.$student($record)->full_name)
            ->modalDescription('The transcript is numbered and listed under Issued documents.')
            ->schema([TextInput::make('purpose')->label('Purpose')->placeholder('e.g. Employment, Board examination')->maxLength(255)])
            ->action(function ($record, array $data, Action $action) use ($student) {
                abort_unless((bool) auth()->user()?->can('registrar.documents'), 403);
                try {
                    $issuance = app(DocumentService::class)->issue(DocumentType::Transcript, $student($record), null, $data['purpose'] ?? null, auth()->user());
                } catch (ValidationException $e) {
                    Notification::make()->danger()->title('TOR not issued')->body(collect($e->errors())->flatten()->first())->send();
                    $action->halt();
                }
                $url = route('documents.issuance', $issuance);
                $this->js('window.open('.json_encode($url).', "_blank")');
                Notification::make()->success()->title("TOR {$issuance->control_no} issued")
                    ->actions([Action::make('open')->label('Open PDF')->url($url, shouldOpenInNewTab: true)])->send();
            });
    }
}
