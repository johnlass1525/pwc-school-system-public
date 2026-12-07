<?php

namespace App\Modules\Registrar\Enums;

use Filament\Support\Contracts\HasLabel;

/** Type of a Senior High subject, printed on SF9-SHS and SF10-SHS. */
enum ShsSubjectType: string implements HasLabel
{
    case Core = 'core';
    case Applied = 'applied';
    case Specialized = 'specialized';
    case Elective = 'elective';

    public function getLabel(): string
    {
        return match ($this) {
            self::Core => 'Core',
            self::Applied => 'Applied',
            self::Specialized => 'Specialized',
            self::Elective => 'Elective',
        };
    }
}
