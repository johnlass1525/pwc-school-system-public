<?php

namespace App\Modules\HR\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum EmploymentStatus: string implements HasColor, HasLabel
{
    case Probationary = 'probationary';
    case Regular = 'regular';
    case Contractual = 'contractual';
    case PartTime = 'part_time';
    case Consultant = 'consultant';
    case Resigned = 'resigned';
    case Terminated = 'terminated';
    case Retired = 'retired';

    public function getLabel(): string
    {
        return match ($this) {
            self::PartTime => 'Part-time',
            default => ucfirst($this->value),
        };
    }

    public function getColor(): string
    {
        return $this->isActive() ? 'success' : 'gray';
    }

    /** Still working at the school. */
    public function isActive(): bool
    {
        return in_array($this, [self::Probationary, self::Regular, self::Contractual, self::PartTime, self::Consultant], true);
    }

    /** @return array<int, self> */
    public static function active(): array
    {
        return array_values(array_filter(self::cases(), fn (self $s) => $s->isActive()));
    }

    /** @return list<self> */
    public static function eligibleForLeave(): array
    {
        return array_values(array_filter(self::active(), fn (self $status): bool => $status !== self::Probationary));
    }
}
