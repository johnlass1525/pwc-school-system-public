<?php

namespace App\Modules\Registrar\Enums;

use Filament\Support\Contracts\HasLabel;

enum TermType: string implements HasLabel
{
    case FullYear = 'full_year';
    case FirstSemester = 'first_semester';
    case SecondSemester = 'second_semester';
    case Summer = 'summer';

    public function getLabel(): string
    {
        return match ($this) {
            self::FullYear => 'Full year',
            self::FirstSemester => '1st Semester',
            self::SecondSemester => '2nd Semester',
            self::Summer => 'Summer',
        };
    }
}
