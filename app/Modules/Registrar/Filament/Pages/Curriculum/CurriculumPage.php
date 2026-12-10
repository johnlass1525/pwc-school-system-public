<?php

namespace App\Modules\Registrar\Filament\Pages\Curriculum;

use App\Modules\Accounts\Support\PageAccess;
use App\Support\Filament\InSidebarSection;
use Filament\Pages\Page;
use UnitEnum;

/**
 * Registrar > Curriculum (old system's CURRICULUM menu): Courses & Strands, Subject Maintenance, Subjects Without
 * Credit Unit, Courses Curriculum, Copy/Delete Curriculum and List of Course Offering Subject. Each page needs its page
 * access and registrar.view.
 */
abstract class CurriculumPage extends Page
{
    use InSidebarSection;

    protected static string|UnitEnum|null $navigationGroup = 'Registrar';

    protected static ?string $navigationParentItem = 'Curriculum';

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class) && (bool) auth()->user()?->can('registrar.view');
    }

    /** Changing curricula or subjects needs registrar.setup. */
    protected static function canChange(): bool
    {
        return (bool) auth()->user()?->can('registrar.setup');
    }
}
