<?php

namespace App\Modules\Accounting\Filament\Resources\Payments\Pages;

use App\Modules\Accounting\Filament\Pages\Payment;
use App\Modules\Accounting\Filament\Resources\Payments\PaymentResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;

class ManagePayments extends ManageRecords
{
    protected static string $resource = PaymentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('new')->label('New payment')->icon(Heroicon::OutlinedBanknotes)
                ->visible(fn () => Payment::canAccess())
                ->url(fn () => Payment::getUrl()),
        ];
    }
}
