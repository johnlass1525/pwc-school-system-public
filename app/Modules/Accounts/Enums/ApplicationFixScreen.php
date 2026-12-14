<?php

namespace App\Modules\Accounts\Enums;

enum ApplicationFixScreen: string
{
    case MissingRoom = 'room-info-not-found';
    case ClassProgram = 'check-class-program-error';
    case RoomAssignment = 'check-room-assignment-error';

    public function label(): string
    {
        return match ($this) {
            self::MissingRoom => 'Room Info Not Found',
            self::ClassProgram => 'Check Class Program Error',
            self::RoomAssignment => 'Check Room Assignment Error',
        };
    }

    public function permissionKey(): string
    {
        return 'accounts.application_fix.'.str_replace('-', '_', $this->value);
    }
}
