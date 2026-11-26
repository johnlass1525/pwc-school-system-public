<?php

namespace App\Modules\Registrar\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Each college course runs two sets of curricula: Regular (day classes, up to 4th year)
 * and Evening (lighter load per term, up to 5th year).
 */
enum ClassSchedule: string implements HasLabel
{
    case Regular = 'regular';
    case Evening = 'evening';

    public function getLabel(): string
    {
        return ucfirst($this->value);
    }

    /** Short code used in curriculum codes: BSIT-2021 (regular), BSIT-EVE-2021 (evening). */
    public function codePart(): string
    {
        return $this === self::Evening ? '-EVE' : '';
    }
}
