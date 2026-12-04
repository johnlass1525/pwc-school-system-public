<?php

namespace App\Modules\Registrar\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * The class of a curriculum. College courses: Regular (day classes, up to 4th year) and Evening (lighter load
 * per term, up to 5th year). Senior High strands: Private and Public (students from a public school).
 */
enum ClassSchedule: string implements HasLabel
{
    case Regular = 'regular';
    case Evening = 'evening';
    case Private = 'private';
    case Public = 'public';

    public function getLabel(): string
    {
        return ucfirst($this->value);
    }

    /** Short code used in curriculum codes: BSIT-2021 (regular), BSIT-EVE-2021 (evening), TECHPRO-PUB-2026 (public). */
    public function codePart(): string
    {
        return match ($this) {
            self::Evening => '-EVE',
            self::Public => '-PUB',
            default => '',
        };
    }

    /** @return array<int, self> the classes a department's curricula use */
    public static function forDepartment(?Department $department): array
    {
        return match ($department) {
            Department::SeniorHigh => [self::Private, self::Public],
            // Pre-Nursery to Grade 10 curricula are Regular only.
            Department::Preschool, Department::Elementary, Department::JuniorHigh => [self::Regular],
            default => [self::Regular, self::Evening],
        };
    }

    /** @return array<string, string> value => label, for a department */
    public static function optionsFor(?Department $department): array
    {
        return collect(self::forDepartment($department))->mapWithKeys(fn (self $c) => [$c->value => $c->getLabel()])->all();
    }

    public static function defaultFor(?Department $department): self
    {
        return self::forDepartment($department)[0];
    }
}
