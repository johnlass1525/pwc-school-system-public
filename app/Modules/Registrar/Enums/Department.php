<?php

namespace App\Modules\Registrar\Enums;

use Filament\Support\Contracts\HasLabel;

enum Department: string implements HasLabel
{
    case Preschool = 'preschool';
    case Elementary = 'elementary';
    case JuniorHigh = 'junior_high';
    case SeniorHigh = 'senior_high';
    case College = 'college';

    public function getLabel(): string
    {
        return match ($this) {
            self::Preschool => 'Preschool',
            self::Elementary => 'Elementary',
            self::JuniorHigh => 'Junior High School',
            self::SeniorHigh => 'Senior High School',
            self::College => 'College',
        };
    }

    /** Form state may hold the enum or its raw value. */
    public static function fromState(mixed $state): ?self
    {
        return $state instanceof self ? $state : self::tryFrom((string) $state);
    }

    /** Senior High and College enroll per semester; the rest enroll for the whole school year. */
    public function enrollsPerSemester(): bool
    {
        return in_array($this, [self::SeniorHigh, self::College], true);
    }

    /** Senior High (strands) and College (degree programs) require a program on enrollment. */
    public function requiresProgram(): bool
    {
        return $this->enrollsPerSemester();
    }

    public function acceptsTerm(TermType $type): bool
    {
        return $this->enrollsPerSemester() ? $type !== TermType::FullYear : $type === TermType::FullYear;
    }

    /** @return array<string, mixed> */
    public function grading(): array
    {
        return config("grading.departments.{$this->value}");
    }

    public function usesPointScale(): bool
    {
        return $this->grading()['scale'] === 'points';
    }
}
