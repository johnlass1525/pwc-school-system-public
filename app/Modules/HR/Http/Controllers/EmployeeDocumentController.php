<?php

namespace App\Modules\HR\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounts\Support\PageAccess;
use App\Modules\HR\Filament\Resources\Employees\EmployeeResource;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Services\EmployeeDocumentService;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use OwenIt\Auditing\Events\AuditCustom;

class EmployeeDocumentController extends Controller
{
    public function show(Employee $employee, EmployeeDocumentService $documents): Response
    {
        abort_unless(PageAccess::allows(EmployeeResource::class), 403);
        Gate::authorize('view', $employee);
        Gate::authorize('viewSensitive', $employee);

        $response = $documents->employeeFilePdf($employee)
            ->stream(Str::slug('employee-201-'.$employee->employee_no).'.pdf')
            ->header('Cache-Control', 'private, no-store');

        $employee->auditEvent = 'opened_201_file';
        $employee->isCustomEvent = true;
        $employee->auditCustomOld = [];
        $employee->auditCustomNew = ['document' => 'Employee 201 file'];
        event(new AuditCustom($employee));

        return $response;
    }
}
