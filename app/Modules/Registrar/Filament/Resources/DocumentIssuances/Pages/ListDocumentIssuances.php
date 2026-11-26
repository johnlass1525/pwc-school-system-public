<?php

namespace App\Modules\Registrar\Filament\Resources\DocumentIssuances\Pages;

use App\Modules\Registrar\Filament\Resources\DocumentIssuances\DocumentIssuanceResource;
use Filament\Resources\Pages\ListRecords;

class ListDocumentIssuances extends ListRecords
{
    protected static string $resource = DocumentIssuanceResource::class;
}
