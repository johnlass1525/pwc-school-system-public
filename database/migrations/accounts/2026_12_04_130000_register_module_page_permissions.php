<?php

use App\Models\User;
use App\Modules\Accounts\Support\PageAccess;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            Permission::findOrCreate('hr.evaluate', 'web');

            $requirements = $this->previousAccessRequirements();
            foreach (array_keys($requirements) as $page) {
                Permission::findOrCreate(PageAccess::permission($page), 'web');
            }

            foreach (Role::query()->where('guard_name', 'web')->with('permissions')->get() as $role) {
                $this->preserveAccess($role, $requirements);
            }

            User::query()->whereHas('permissions')->with('permissions')->chunkById(200, function ($users) use ($requirements): void {
                foreach ($users as $user) {
                    $this->preserveAccess($user, $requirements);
                }
            });
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Keep subsequent grants made by administrators.
    }

    /** @return array<string, list<string>> */
    private function previousAccessRequirements(): array
    {
        $personnel = ['page.hr.employees'];
        $leaveApplications = ['page.hr.leave_requests', 'page.hr.leave_approval'];
        $leaveSettings = ['page.hr.leave_types'];
        $attendance = ['page.hr.attendance'];
        $evaluations = ['hr.approve_leave'];
        $payment = ['page.fees.payment'];

        $requirements = [
            'accounts.personnel_profile' => $personnel,
            'hr.previous_employment' => $personnel,
            'hr.service_record' => $personnel,
            'hr.education' => $personnel,
            'hr.official_business' => $personnel,
            'hr.assign_rfid' => $personnel,
            'hr.fingerprint_enrollment' => $personnel,
            'hr.leave_summary' => $leaveApplications,
            'hr.manual_leave_update' => $leaveApplications,
            'hr.apply_leave_credit' => $leaveSettings,
            'hr.start_leave_interval' => $leaveSettings,
            'hr.biometric_punch_history' => $attendance,
            'hr.evaluations' => $evaluations,
            'hr.questionnaires' => $evaluations,
            'fees.installment_fees' => $payment,
            'fees.other_school_fees' => $payment,
            'registrar.copy_class_program' => ['page.registrar.class_programs'],
        ];

        foreach (PageAccess::pages() as $key => [, $group, , $abilities]) {
            if (str_starts_with($key, 'hr.reports.')) {
                $requirements[$key] = $personnel;
            } elseif (str_starts_with($key, 'hr.edtr.')) {
                $requirements[$key] = $attendance;
            } elseif (str_starts_with($group, 'Enrollment - ') && ! isset($requirements[$key])) {
                $requirements[$key] = [in_array('registrar.enroll', $abilities, true) ? 'registrar.enroll' : 'registrar.view'];
            }
        }

        return $requirements;
    }

    /** @param array<string, list<string>> $requirements */
    private function preserveAccess(User|Role $grantee, array $requirements): void
    {
        $existing = $grantee->permissions->pluck('name')->all();
        $permissions = [];

        foreach ($requirements as $page => $previous) {
            if (array_intersect($previous, $existing) !== []) {
                $permissions[] = PageAccess::permission($page);
            }
        }

        if ($permissions !== []) {
            $grantee->givePermissionTo($permissions);
        }
    }
};
