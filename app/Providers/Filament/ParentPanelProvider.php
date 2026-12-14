<?php

namespace App\Providers\Filament;

use function Filament\Support\original_request;

class ParentPanelProvider extends StudentPanelProvider
{
    protected const PORTAL = 'parent';

    protected const PORTAL_NAME = 'Parent Portal';

    protected function navigationParameters(): array
    {
        return array_filter(['student' => original_request()->integer('student')]);
    }
}
