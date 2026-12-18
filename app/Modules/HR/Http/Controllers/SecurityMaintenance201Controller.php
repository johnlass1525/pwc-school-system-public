<?php

namespace App\Modules\HR\Http\Controllers;

use App\Modules\HR\Filament\Pages\SecurityMaintenanceFiles;
use App\Modules\HR\Models\SecurityMaintenancePerson;
use App\Modules\HR\Services\EmployeeDocumentService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use OwenIt\Auditing\Events\AuditCustom;

class SecurityMaintenance201Controller
{
    public function __invoke(SecurityMaintenancePerson $person, EmployeeDocumentService $documents): Response
    {
        abort_unless(SecurityMaintenanceFiles::canAccess(), 403);
        $response = Pdf::loadView('hr::documents.security-maintenance-201', [
            'person' => $person,
            'photo' => $documents->profilePhoto($person->photo_path),
        ])->setPaper(config('school.paper', 'letter'))
            ->stream(Str::slug('personnel-201-'.$person->personnel_no).'.pdf')
            ->header('Cache-Control', 'private, no-store');

        $person->auditEvent = 'opened_201_file';
        $person->isCustomEvent = true;
        $person->auditCustomOld = [];
        $person->auditCustomNew = ['document' => 'Security and Maintenance 201 File'];
        event(new AuditCustom($person));

        return $response;
    }
}
