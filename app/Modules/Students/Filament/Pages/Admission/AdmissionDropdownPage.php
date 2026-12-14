<?php

namespace App\Modules\Students\Filament\Pages\Admission;

use App\Support\Filament\InSidebarSection;

/** An Admission page listed in one of its dropdowns (Student's Info Mgmt, Search). */
abstract class AdmissionDropdownPage extends AdmissionPage
{
    use InSidebarSection;
}
