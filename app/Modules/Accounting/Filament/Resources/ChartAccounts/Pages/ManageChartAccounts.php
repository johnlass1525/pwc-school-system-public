<?php

namespace App\Modules\Accounting\Filament\Resources\ChartAccounts\Pages;

use App\Modules\Accounting\Filament\Resources\ChartAccounts\ChartAccountResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;

class ManageChartAccounts extends ManageRecords
{
    protected static string $resource = ChartAccountResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('print')->label('Print')->icon(Heroicon::OutlinedPrinter)->color('gray')
                ->url(route('books-documents.chart'), shouldOpenInNewTab: true),
            CreateAction::make()->label('New account'),
        ];
    }
}
