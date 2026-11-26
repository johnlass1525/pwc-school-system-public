<?php

namespace App\Modules\Students\Enums;

use Filament\Support\Contracts\HasLabel;

enum GuardianRelationship: string implements HasLabel
{
    case Mother = 'mother';
    case Father = 'father';
    case Guardian = 'guardian';
    case Grandparent = 'grandparent';
    case Sibling = 'sibling';
    case Other = 'other';

    public function getLabel(): string
    {
        return ucfirst($this->value);
    }
}
