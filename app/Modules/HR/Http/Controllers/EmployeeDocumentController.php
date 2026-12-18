<?php

namespace App\Modules\HR\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounts\Support\PageAccess;
use App\Modules\HR\Filament\Pages\PersonnelBatchPrint;
use App\Modules\HR\Filament\Pages\SecurityMaintenanceFiles;
use App\Modules\HR\Filament\Resources\Employees\EmployeeResource;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Services\EmployeeDocumentService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use OwenIt\Auditing\Events\AuditCustom;

class EmployeeDocumentController extends Controller
{
    public function show(Employee $employee, EmployeeDocumentService $documents): Response
    {
        abort_unless(PageAccess::allows(EmployeeResource::class)
            || ($employee->security_maintenance_type !== null && SecurityMaintenanceFiles::canAccess()), 403);
        Gate::authorize('view', $employee);
        Gate::authorize('viewSensitive', $employee);

        $response = $documents->employeeFilePdf($employee)
            ->stream(Str::slug('employee-201-'.$employee->employee_no).'.pdf')
            ->header('Cache-Control', 'private, no-store');

        $this->auditOpening($employee);

        return $response;
    }

    public function batch(Request $request, EmployeeDocumentService $documents): Response
    {
        abort_unless(PersonnelBatchPrint::canAccess(), 403);
        $data = $request->validate(['employees' => ['required', 'array', 'min:1'], 'employees.*' => ['required', 'integer', 'distinct']]);
        $employees = Employee::withTrashed()->whereKey($data['employees'])->orderBy('last_name')->orderBy('first_name')->orderBy('id')->get();
        abort_unless($employees->count() === count($data['employees']), 404);

        foreach ($employees as $employee) {
            Gate::authorize('view', $employee);
            Gate::authorize('viewSensitive', $employee);
        }

        $response = $documents->employeeFilesPdf($employees)->stream('employee-201-batch.pdf')->header('Cache-Control', 'private, no-store');
        foreach ($employees as $employee) {
            $this->auditOpening($employee);
        }

        return $response;
    }

    private function auditOpening(Employee $employee): void
    {
        $employee->auditEvent = 'opened_201_file';
        $employee->isCustomEvent = true;
        $employee->auditCustomOld = [];
        $employee->auditCustomNew = ['document' => 'Employee 201 file'];
        event(new AuditCustom($employee));
    }
}
