<?php

namespace App\Modules\Payroll\Enums;

use App\Models\User;
use Filament\Support\Contracts\HasLabel;

enum WarehouseRequestType: string implements HasLabel
{
    case Department = 'department';
    case Procurement = 'procurement';

    public function screen(): string
    {
        return match ($this) {
            self::Department => 'department-requests',
            self::Procurement => 'procurement-requests',
        };
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Department => 'Warehouse request',
            self::Procurement => 'Purchase request',
        };
    }

    public function canReview(User $user): bool
    {
        return match ($this) {
            self::Department => $user->canAny(['warehouse.manage', 'warehouse.process_department_requests']),
            self::Procurement => $user->can('warehouse.approve_procurement'),
        };
    }

    public function canManageQueue(User $user): bool
    {
        return $this->canReview($user) || $user->can('warehouse.manage');
    }
}
