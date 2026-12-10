<?php

namespace App\Modules\Registrar\Filament\Pages\Admission;

use App\Modules\Registrar\Filament\Pages\EntranceDataPage;
use App\Modules\Registrar\Services\EntranceDataService;
use App\Modules\Students\Models\Student;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

/**
 * Registrar > Admission Requirements > Student Admission: the students admitted in a school year with their documents;
 * Documents records the admission date and the documents presented (the student's Entrance Data). Needs
 * registrar.documents to change.
 */
class StudentAdmission extends AdmissionRequirementsReport
{
    protected static ?string $title = 'Student Admission';

    protected static ?string $slug = 'admission/students';

    public function table(Table $table): Table
    {
        return parent::table($table)
            ->recordActions([
                Action::make('documents')->label('Documents')->icon(Heroicon::OutlinedClipboardDocumentCheck)
                    ->visible(fn () => static::canChange())
                    ->modalHeading(fn (Student $record) => "Admission documents of {$record->full_name}")
                    ->fillForm(fn (Student $record) => [
                        'admission_date' => ($record->entranceData?->admission_date ?? $record->admitted_on)?->toDateString(),
                        'documents' => $record->entranceData?->documents_presented ?? [],
                    ])
                    ->schema(fn (Student $record) => [
                        DatePicker::make('admission_date')->label('Admission date')->maxDate(now()),
                        $this->status($record)['required'] === []
                            ? TextEntry::make('none')->label('Documents presented')->state('Please set the requirements for the course and school year of entry')->color('danger')
                            : CheckboxList::make('documents')->label('Documents presented')->columns(2)
                                ->options(array_combine($this->status($record)['required'], $this->status($record)['required'])),
                    ])
                    ->action(function (Student $record, array $data) {
                        abort_unless(static::canChange(), 403);
                        app(EntranceDataService::class)->saveDocuments($record, $data['documents'] ?? [], $data['admission_date'] ?? null, auth()->user());
                        $record->unsetRelation('entranceData');
                        $this->forgetStatus($record);
                        Notification::make()->success()->title('Admission documents saved')->body($record->full_name)->send();
                    }),
                Action::make('entranceData')->label('Entrance data')->icon(Heroicon::OutlinedClipboardDocumentList)->color('gray')
                    ->visible(fn () => EntranceDataPage::canAccess())
                    ->url(fn (Student $record) => EntranceDataPage::getUrl(['student' => $record->id])),
            ]);
    }
}
