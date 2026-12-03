<?php

namespace App\Modules\Registrar\Filament\Pages\Concerns;

use App\Modules\Registrar\Services\EnrollmentPrintService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

/**
 * A Print button for Enrollment > Reports and Statistics pages: the page says what to print (printPayload()), the
 * PDF opens in a new tab, with an "Open PDF" link in case the browser blocks the pop-up.
 */
trait PrintsEnrollmentReport
{
    /** @return array<string, mixed> title, subtitle, and columns + rows or view + data (see EnrollmentPrintService) */
    abstract protected function printPayload(): array;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('print')
                ->label('Print')
                ->icon(Heroicon::OutlinedPrinter)
                ->color('gray')
                ->action(function () {
                    $url = route('documents.enrollment-report', app(EnrollmentPrintService::class)->remember([
                        'title' => (string) $this->getTitle(),
                        ...$this->printPayload(),
                    ]));
                    $this->js('window.open('.json_encode($url).', "_blank")');
                    Notification::make()->success()->title('Printout ready')
                        ->actions([Action::make('open')->label('Open PDF')->url($url, shouldOpenInNewTab: true)])
                        ->send();
                }),
        ];
    }
}
