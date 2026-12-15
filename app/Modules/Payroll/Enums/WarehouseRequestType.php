<?php

namespace App\Modules\Payroll\Enums;

enum WarehouseRequestType: string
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

    public function approvalAbility(): string
    {
        return match ($this) {
            self::Department => 'warehouse.manage',
            self::Procurement => 'warehouse.approve_procurement',
        };
    }
}
