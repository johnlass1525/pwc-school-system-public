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

    /**
     * Only College enrolls per semester. Pre-Nursery to Grade 10 and Senior High enroll for the whole school year
     * (user decision 2026-12-03); a Senior High full-year load carries both semesters of its curriculum.
     */
    public function enrollsPerSemester(): bool
    {
        return $this === self::College;
    }

    /** Senior High (strands) and College (degree programs) require a program on enrollment. */
    public function requiresProgram(): bool
    {
        return in_array($this, [self::SeniorHigh, self::College], true);
    }

    /**
     * Terms a curriculum is laid out in: Senior High curricula keep their 1st and 2nd Semester lists (taken together
     * in the full-year enrollment), College uses its semesters and summer, the rest a full-year list.
     *
     * @return array<int, TermType>
     */
    public function curriculumTermTypes(): array
    {
        return match ($this) {
            self::SeniorHigh => [TermType::FirstSemester, TermType::SecondSemester],
            self::College => array_values(array_filter(TermType::cases(), fn (TermType $t) => $t !== TermType::FullYear)),
            default => [TermType::FullYear],
        };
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
