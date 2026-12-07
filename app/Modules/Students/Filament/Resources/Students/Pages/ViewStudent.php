<?php

namespace App\Modules\Students\Filament\Resources\Students\Pages;

use App\Modules\Students\Filament\Resources\Students\StudentResource;
use App\Modules\Registrar\Enums\DocumentType;
use App\Modules\Registrar\Filament\Actions\IssueDocumentAction;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Support\Icons\Heroicon;
use Filament\Resources\Pages\ViewRecord;

class ViewStudent extends ViewRecord
{
    protected static string $resource = StudentResource::class;

    public function getTitle(): string
    {
        return $this->record->full_name;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('criticalInfo')
                ->label('Change critical info.')
                ->icon(Heroicon::OutlinedShieldExclamation)
                ->color('gray')
                ->visible(fn () => \App\Modules\Students\Filament\Pages\ChangeCriticalInfo::canAccess())
                ->url(fn () => \App\Modules\Students\Filament\Pages\ChangeCriticalInfo::getUrl(['student' => $this->record->id])),
            Action::make('checklist')
                ->label('Curriculum checklist')
                ->icon(Heroicon::OutlinedClipboardDocumentList)
                ->color('gray')
                ->visible(fn () => $this->record->curriculum_id !== null && auth()->user()->can('registrar.view'))
                ->url(fn () => StudentResource::getUrl('checklist', ['record' => $this->record])),
            ActionGroup::make([
                IssueDocumentAction::make(DocumentType::Transcript, fn () => $this->record),
                IssueDocumentAction::make(DocumentType::GoodMoral, fn () => $this->record),
                // DepEd SF10 (Permanent Record, formerly Form 137) of each level the student studied here.
                ...collect(['es' => 'SF10-ES (Elementary)', 'jhs' => 'SF10-JHS (Junior High)', 'shs' => 'SF10-SHS (Senior High)'])
                    ->map(fn (string $label, string $level) => Action::make("sf10_{$level}")
                        ->label($label)
                        ->icon(Heroicon::OutlinedDocumentText)
                        ->visible(fn () => auth()->user()->can('registrar.documents')
                            && array_key_exists($level, app(\App\Modules\Registrar\Services\SchoolFormService::class)->sf10Levels($this->record)))
                        ->url(fn () => route('documents.sf10', ['student' => $this->record, 'level' => $level]), shouldOpenInNewTab: true))
                    ->values()->all(),
            ])
                ->label('Print')
                ->icon(Heroicon::OutlinedPrinter)
                ->button()
                ->color('gray'),
            EditAction::make(),
        ];
    }
}
