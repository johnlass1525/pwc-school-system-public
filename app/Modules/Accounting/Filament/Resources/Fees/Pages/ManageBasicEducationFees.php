<?php

namespace App\Modules\Accounting\Filament\Resources\Fees\Pages;

use App\Modules\Accounting\Filament\Resources\Fees\FeeResource;

/** Fee maintenance > Fees > BED / SHS: fees of Preschool to Senior High (Basic Education and SHS strands). */
class ManageBasicEducationFees extends ManageFees
{
    protected static ?string $title = 'BED / SHS fees';

    protected static ?string $breadcrumb = 'BED / SHS fees';

    public function feeScope(): string
    {
        return FeeResource::BASIC_EDUCATION;
    }
}
