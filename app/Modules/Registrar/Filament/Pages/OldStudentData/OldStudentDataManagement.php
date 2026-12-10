<?php

namespace App\Modules\Registrar\Filament\Pages\OldStudentData;

use App\Modules\Accounts\Support\PageAccess;
use Filament\Pages\Page;
use UnitEnum;

/**
 * Registrar > Old Student Data Mgmt (old system's GRADE-SHEET ENCODING MAIN PAGE): the three ways to encode grades of
 * terms taken before this system (OldStudentGradeEncoding). Listed in the sidebar by RegistrarMenu; needs its page
 * access (the Grade Encoding page its own), registrar.view and registrar.documents.
 */
class OldStudentDataManagement extends Page
{
    protected static string|UnitEnum|null $navigationGroup = 'Registrar';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'Grade-Sheet Encoding';

    protected static ?string $slug = 'old-student-data';

    protected string $view = 'registrar::old-student-data.index';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return PageAccess::allows(static::class) && (bool) $user?->can('registrar.view') && (bool) $user?->can('registrar.documents');
    }

    /** @return array<string, string> label => URL, like the old page's Operation list */
    public function operations(): array
    {
        return collect(OldStudentGradeEncoding::MODES)
            ->mapWithKeys(fn (string $label, string $mode) => [$label => OldStudentGradeEncoding::getUrl(['mode' => $mode])])
            ->all();
    }
}
