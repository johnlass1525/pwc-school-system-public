<?php

namespace App\Modules\Registrar\Enums;

use Filament\Support\Contracts\HasLabel;

/** A subject's lecture or laboratory part; each can have its own schedule. Also used for room type. */
enum ClassComponent: string implements HasLabel
{
    case Lec = 'lec';
    case Lab = 'lab';

    public function getLabel(): string
    {
        return ucfirst($this->value);
    }
}
