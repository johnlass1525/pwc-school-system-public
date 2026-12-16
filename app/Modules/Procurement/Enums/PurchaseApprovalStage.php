<?php

namespace App\Modules\Procurement\Enums;

use Filament\Support\Contracts\HasLabel;

enum PurchaseApprovalStage: string implements HasLabel
{
    case Canvassing = 'canvassing';
    case Requester = 'requester';
    case UnitHead = 'unit_head';
    case Accounting = 'accounting';
    case Procurement = 'procurement';
    case Approved = 'approved';

    public function getLabel(): string
    {
        return match ($this) {
            self::Canvassing => 'Canvassing',
            self::Requester => 'Awaiting requester confirmation',
            self::UnitHead => 'Awaiting unit head approval',
            self::Accounting => 'Awaiting Accounting approval',
            self::Procurement => 'Awaiting Procurement approval',
            self::Approved => 'Approved for purchase',
        };
    }

    public function nextApproval(): ?self
    {
        return match ($this) {
            self::UnitHead => self::Accounting,
            self::Accounting => self::Procurement,
            self::Procurement => self::Approved,
            default => null,
        };
    }
}
