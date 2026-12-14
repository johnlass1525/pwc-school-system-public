<?php

namespace App\Modules\Accounts\Enums;

enum ParameterScreen: string
{
    case Birthday = 'birthday-message';
    case Curriculum = 'lock-curriculum';
    case Fees = 'lock-fees';
    case Security = 'e-security';
    case Validity = 'user-account-validity';
    case School = 'system-setting';
    case Links = 'module-links';
    case Advising = 'enrollment-advising-rules';
    case Other = 'other-system-setting';

    public function label(): string
    {
        return match ($this) {
            self::Birthday => 'Set Birthday Message',
            self::Curriculum => 'Lock Curriculum',
            self::Fees => 'Lock Fees',
            self::Security => 'eSecurity',
            self::Validity => 'User Account Validity',
            self::School => 'System Setting',
            self::Links => 'Manage Module/Submodule Links',
            self::Advising => 'Set Enrollment-advising Rules',
            self::Other => 'Other System Setting',
        };
    }

    public function permissionKey(): string
    {
        return 'accounts.parameters.'.str_replace('-', '_', $this->value);
    }
}
