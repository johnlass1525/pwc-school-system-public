<?php

namespace App\Modules\Accounting\Filament\Resources\Fees\Pages;

use App\Modules\Accounting\Filament\Resources\Fees\FeeResource;

/** Fee maintenance > Fees > College: fees of College courses. */
class ManageCollegeFees extends ManageFees
{
    protected static ?string $title = 'College fees';

    protected static ?string $breadcrumb = 'College fees';

    public function feeScope(): string
    {
        return FeeResource::COLLEGE;
    }
}
