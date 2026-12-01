<?php

namespace App\Modules\Registrar\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Type of room, as listed in the school's room inventory. */
enum RoomType: string implements HasColor, HasLabel
{
    case Classroom = 'classroom';
    case LectureRoom = 'lecture_room';
    case Laboratory = 'laboratory';
    case ComputerLaboratory = 'computer_laboratory';
    case Library = 'library';
    case Gymnasium = 'gymnasium';
    case Office = 'office';
    case Room = 'room';
    case Other = 'other';

    public function getLabel(): string
    {
        return match ($this) {
            self::Classroom => 'Classroom',
            self::LectureRoom => 'AVR & Lecture Room',
            self::Laboratory => 'Laboratory',
            self::ComputerLaboratory => 'Computer Laboratory',
            self::Library => 'Library',
            self::Gymnasium => 'Gymnasium / Court',
            self::Office => 'Office',
            self::Room => 'Room',
            self::Other => 'Other',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Classroom, self::Room => 'gray',
            self::LectureRoom => 'info',
            self::Laboratory, self::ComputerLaboratory => 'primary',
            self::Library, self::Gymnasium => 'success',
            self::Office, self::Other => 'warning',
        };
    }

    /** Usual setting for "For subject assignment" when the type is picked. */
    public function usedForClasses(): bool
    {
        return ! in_array($this, [self::Office, self::Other], true);
    }
}
