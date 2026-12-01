<?php

namespace App\Modules\Students\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** How the student entered the school. */
enum EntryStatus: string implements HasColor, HasLabel
{
    case New = 'new';
    case Transferee = 'transferee';
    case Returnee = 'returnee';
    case Shiftee = 'shiftee';
    case CrossEnrollee = 'cross_enrollee';
    case SecondCourser = 'second_courser';

    public function getLabel(): string
    {
        return match ($this) {
            self::New => 'New student',
            self::Transferee => 'Transferee',
            self::Returnee => 'Returnee',
            self::Shiftee => 'Shiftee',
            self::CrossEnrollee => 'Cross-enrollee',
            self::SecondCourser => 'Second courser',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::New => 'success',
            self::Transferee, self::SecondCourser => 'info',
            self::Returnee, self::Shiftee => 'warning',
            self::CrossEnrollee => 'gray',
        };
    }

    /** Entry statuses that come with a previous school or course. */
    public function hasPreviousSchool(): bool
    {
        return in_array($this, [self::Transferee, self::CrossEnrollee, self::SecondCourser, self::Returnee], true);
    }
}
