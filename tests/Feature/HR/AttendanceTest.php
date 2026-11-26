<?php

namespace Tests\Feature\HR;

use App\Modules\HR\Filament\Resources\AttendanceLogs\Pages\ManageAttendanceLogs;
use App\Modules\HR\Filament\Resources\Departments\DepartmentResource;
use App\Modules\HR\Filament\Resources\Employees\EmployeeResource;
use App\Modules\HR\Filament\Resources\LeaveRequests\LeaveRequestResource;
use App\Modules\HR\Filament\Resources\LeaveTypes\LeaveTypeResource;
use App\Modules\HR\Filament\Resources\Positions\PositionResource;
use App\Modules\HR\Filament\Resources\AttendanceLogs\AttendanceLogResource;
use App\Modules\HR\Models\AttendanceLog;
use App\Modules\HR\Services\AttendanceService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

class AttendanceTest extends HrTestCase
{
    private function csv(string $content): string
    {
        $path = tempnam(sys_get_temp_dir(), 'att').'.csv';
        file_put_contents($path, $content);

        return $path;
    }

    public function test_late_and_undertime_follow_the_schedule(): void
    {
        config(['hr.schedule.time_in' => '08:00', 'hr.schedule.time_out' => '17:00', 'hr.schedule.grace_minutes' => 5]);
        $service = app(AttendanceService::class);

        $this->assertSame(['minutes_late' => 0, 'minutes_undertime' => 0], $service->computeMinutes('08:05:00', '17:00:00'));
        $this->assertSame(['minutes_late' => 10, 'minutes_undertime' => 30], $service->computeMinutes('08:15:00', '16:30:00'));
        $this->assertSame(['minutes_late' => 0, 'minutes_undertime' => 0], $service->computeMinutes('07:30:00', null));
    }

    public function test_imports_a_time_clock_csv_using_first_and_last_punch(): void
    {
        $ana = $this->hire(['biometric_id' => '7']);
        $ben = $this->hire(['first_name' => 'Ben', 'biometric_id' => '8']);

        $path = $this->csv(implode("\n", [
            'AC-No.,Name,Date/Time',
            '7,Ana,2026-11-23 07:55:10',
            '7,Ana,2026-11-23 12:01:00',
            '7,Ana,2026-11-23 17:05:00',
            '8,Ben,2026-11-23 08:20:00',      // only one punch
            '99,Ghost,2026-11-23 08:00:00',   // unknown
            '7,Ana,not a date',
        ]));

        $result = app(AttendanceService::class)->import($path);

        $this->assertSame(['punches' => 4, 'days' => 2, 'skipped_manual' => 0, 'unknown_ids' => ['99'], 'invalid_rows' => 1], $result);

        $anaDay = AttendanceLog::query()->where('employee_id', $ana->id)->sole();
        $this->assertSame(['07:55:10', '17:05:00', 0, 0], [$anaDay->time_in, $anaDay->time_out, $anaDay->minutes_late, $anaDay->minutes_undertime]);

        $benDay = AttendanceLog::query()->where('employee_id', $ben->id)->sole();
        $this->assertNull($benDay->time_out);
        $this->assertSame(20, $benDay->minutes_late);
        $this->assertSame('Missing time out', $benDay->remarks);
    }

    public function test_separate_date_and_time_columns_and_employee_numbers(): void
    {
        $ana = $this->hire();

        $path = $this->csv("Employee No,Date,Time\n{$ana->employee_no},2026-11-24,07:59\n{$ana->employee_no},2026-11-24,16:45\n");
        app(AttendanceService::class)->import($path);

        $day = AttendanceLog::query()->sole();
        $this->assertSame(['07:59:00', '16:45:00', 15], [$day->time_in, $day->time_out, $day->minutes_undertime]);
    }

    public function test_reimport_merges_punches_but_never_overwrites_manual_days(): void
    {
        $ana = $this->hire(['biometric_id' => '7']);
        $ben = $this->hire(['first_name' => 'Ben', 'biometric_id' => '8']);
        app(AttendanceService::class)->record($ben, '2026-11-23', '08:00', '17:00', 'manual', 'Seminar');

        app(AttendanceService::class)->import($this->csv("User ID,Timestamp\n7,2026-11-23 07:50\n8,2026-11-23 09:30\n"));
        $result = app(AttendanceService::class)->import($this->csv("User ID,Timestamp\n7,2026-11-23 17:10\n"));

        $this->assertSame(1, $result['days']);
        $anaDay = AttendanceLog::query()->where('employee_id', $ana->id)->sole();
        $this->assertSame(['07:50:00', '17:10:00'], [$anaDay->time_in, $anaDay->time_out]);

        $benDay = AttendanceLog::query()->where('employee_id', $ben->id)->sole();
        $this->assertSame(['08:00:00', 'manual', 'Seminar'], [$benDay->time_in, $benDay->source, $benDay->remarks]);
    }

    public function test_file_without_recognizable_columns_is_rejected(): void
    {
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        app(AttendanceService::class)->import($this->csv("Foo,Bar\n1,2\n"));
    }

    public function test_import_from_the_attendance_screen(): void
    {
        Storage::fake('local');
        $ana = $this->hire(['biometric_id' => '7']);
        $this->actingAs($this->userWithRole('hr_officer'));

        $file = UploadedFile::fake()->createWithContent('punches.csv', "AC-No.,Date/Time\n7,2026-11-25 08:10:00\n7,2026-11-25 17:00:00\n");

        Livewire::test(ManageAttendanceLogs::class)
            ->callAction('import', data: ['file' => $file])
            ->assertHasNoActionErrors()
            ->assertNotified('Attendance imported');

        $this->assertSame(10, AttendanceLog::query()->where('employee_id', $ana->id)->sole()->minutes_late);
    }

    public function test_every_hr_screen_renders_for_hr_and_is_closed_to_others(): void
    {
        $employee = $this->hire(['tin' => '1']);
        app(AttendanceService::class)->record($employee, '2026-11-20', '08:00', '17:00');

        $urls = [
            EmployeeResource::getUrl('index'),
            EmployeeResource::getUrl('create'),
            EmployeeResource::getUrl('view', ['record' => $employee]),
            EmployeeResource::getUrl('edit', ['record' => $employee]),
            LeaveRequestResource::getUrl('index'),
            AttendanceLogResource::getUrl('index'),
            DepartmentResource::getUrl('index'),
            PositionResource::getUrl('index'),
            LeaveTypeResource::getUrl('index'),
        ];

        $this->actingAs($this->userWithRole('hr_officer'));
        foreach ($urls as $url) {
            $this->get($url)->assertOk();
        }

        $this->actingAs($this->userWithRole('cashier'));
        $this->get(EmployeeResource::getUrl('index'))->assertForbidden();
        $this->get(AttendanceLogResource::getUrl('index'))->assertForbidden();
    }
}
