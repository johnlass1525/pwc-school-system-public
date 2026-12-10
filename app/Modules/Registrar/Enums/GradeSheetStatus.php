<?php

namespace App\Modules\Registrar\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * A grade sheet (one grading period of one subject of one section): encoded by the teacher, submitted for
 * verification, then verified by the registrar (visible under Grading Per Exam Period) or returned to the
 * teacher for corrections.
 */
enum GradeSheetStatus: string implements HasColor, HasLabel
{
    case Encoded = 'encoded';
    case Submitted = 'submitted';
    case Returned = 'returned';
    case Verified = 'verified';

    public function getLabel(): string
    {
        return match ($this) {
            self::Encoded => 'Encoded',
            self::Submitted => 'For verification',
            self::Returned => 'Returned to teacher',
            self::Verified => 'Verified',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Encoded => 'gray',
            self::Submitted => 'warning',
            self::Returned => 'danger',
            self::Verified => 'success',
        };
    }

    /**
     * Only verified sheets can't be changed by encoding (Grade Modification changes them); the teacher can still
     * correct grades while the class waits for verification.
     */
    public function isLocked(): bool
    {
        return $this === self::Verified;
    }
}
