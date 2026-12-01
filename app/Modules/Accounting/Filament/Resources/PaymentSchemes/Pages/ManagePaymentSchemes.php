<?php

namespace App\Modules\Accounting\Filament\Resources\PaymentSchemes\Pages;

use App\Modules\Accounting\Filament\Resources\PaymentSchemes\PaymentSchemeResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManagePaymentSchemes extends ManageRecords
{
    protected static string $resource = PaymentSchemeResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('New payment scheme')->modalWidth('4xl')];
    }
}
