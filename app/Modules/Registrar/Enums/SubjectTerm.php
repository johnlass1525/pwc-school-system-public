<?php

namespace App\Modules\Registrar\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * College semesters are split into two terms; each subject runs in one of them.
 * A subject without a term runs the whole semester (and summer is a single block).
 */
enum SubjectTerm: int implements HasLabel
{
    case First = 1;
    case Second = 2;

    public function getLabel(): string
    {
        return match ($this) {
            self::First => '1st Term',
            self::Second => '2nd Term',
        };
    }

    /** Terms apply to college 1st and 2nd semester subjects only. */
    public static function appliesTo(Department $department, TermType|string|null $termType): bool
    {
        $termType = $termType instanceof TermType ? $termType : TermType::tryFrom((string) $termType);

        return $department === Department::College
            && in_array($termType, [TermType::FirstSemester, TermType::SecondSemester], true);
    }
}
