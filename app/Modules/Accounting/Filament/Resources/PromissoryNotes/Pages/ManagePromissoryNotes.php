<?php

namespace App\Modules\Accounting\Filament\Resources\PromissoryNotes\Pages;

use App\Modules\Accounting\Filament\Resources\PromissoryNotes\PromissoryNoteResource;
use App\Support\NumberSequence;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManagePromissoryNotes extends ManageRecords
{
    protected static string $resource = PromissoryNoteResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('New promissory note')->modalWidth('3xl')
                ->mutateDataUsing(function (array $data) {
                    $year = (int) now()->format('Y');

                    return [...$data, 'pn_no' => sprintf('PN-%d-%04d', $year, NumberSequence::next('promissory_note', $year)), 'created_by' => auth()->id()];
                }),
        ];
    }
}
