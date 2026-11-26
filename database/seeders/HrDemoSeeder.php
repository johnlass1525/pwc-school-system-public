<?php

namespace Database\Seeders;

use App\Modules\HR\Enums\EmploymentStatus;
use App\Modules\HR\Enums\PayBasis;
use App\Modules\HR\Models\Department;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\Position;
use App\Modules\HR\Services\AttendanceService;
use App\Modules\HR\Services\EmployeeService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/** Sample departments, positions, employees and two weeks of attendance (local only). */
class HrDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (Employee::query()->exists()) {
            return;
        }

        $basic = Department::query()->create(['code' => 'BED', 'name' => 'Basic Education']);
        $college = Department::query()->create(['code' => 'COL', 'name' => 'College']);
        $admin = Department::query()->create(['code' => 'ADM', 'name' => 'Administration']);

        $teacher = Position::query()->create(['title' => 'Teacher I', 'department_id' => $basic->id]);
        $instructor = Position::query()->create(['title' => 'College Instructor', 'department_id' => $college->id]);
        $registrar = Position::query()->create(['title' => 'Registrar', 'department_id' => $admin->id]);
        $cashier = Position::query()->create(['title' => 'Cashier', 'department_id' => $admin->id]);

        $service = app(EmployeeService::class);
        $people = [
            [$basic, $teacher, EmploymentStatus::Regular, 25000, '2019-06-03'],
            [$basic, $teacher, EmploymentStatus::Regular, 23500, '2021-06-07'],
            [$basic, $teacher, EmploymentStatus::Probationary, 21000, '2026-06-08'],
            [$college, $instructor, EmploymentStatus::Regular, 32000, '2018-08-13'],
            [$college, $instructor, EmploymentStatus::PartTime, 350, '2025-08-11'],
            [$admin, $registrar, EmploymentStatus::Regular, 28000, '2017-01-09'],
            [$admin, $cashier, EmploymentStatus::Regular, 20000, '2022-03-01'],
        ];

        foreach ($people as $i => [$dept, $position, $status, $rate, $hired]) {
            $data = Employee::factory()->make(['department_id' => $dept->id, 'date_hired' => $hired, 'biometric_id' => (string) (101 + $i)])
                ->only(['last_name', 'first_name', 'middle_name', 'birthdate', 'sex', 'contact_no', 'department_id', 'date_hired', 'biometric_id']);

            $service->hire($data, [
                'position_id' => $position->id,
                'employment_status' => $status,
                'pay_basis' => $status === EmploymentStatus::PartTime ? PayBasis::Hourly : PayBasis::Monthly,
                'rate' => $rate,
            ]);
        }

        // Two weeks of attendance, a few late arrivals.
        $attendance = app(AttendanceService::class);
        mt_srand(11);
        foreach (Employee::all() as $employee) {
            for ($d = Carbon::today()->subDays(14); $d->lt(Carbon::today()); $d->addDay()) {
                if ($d->isWeekend()) {
                    continue;
                }
                $in = sprintf('07:%02d:00', mt_rand(40, 59));
                if (mt_rand(1, 8) === 1) {
                    $in = sprintf('08:%02d:00', mt_rand(5, 35));
                }
                $attendance->record($employee, $d->toDateString(), $in, sprintf('17:%02d:00', mt_rand(0, 20)), 'biometric');
            }
        }
    }
}
