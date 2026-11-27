<?php

namespace App\Modules\Accounts\Support;

/**
 * For Filament resources: the page needs its page permission (PageAccess) as well as the policy's viewAny.
 * Filament checks Resource::canAccess() for every page of the resource and for its navigation item.
 */
trait ChecksPageAccess
{
    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class) && static::canViewAny();
    }
}
