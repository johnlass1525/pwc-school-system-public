<?php

namespace Tests\Feature\HR;

use App\Modules\HR\Enums\LeaveStatus;
use App\Modules\HR\Filament\Resources\LeaveRequests\Pages\ManageLeaveRequests;
use App\Modules\HR\Models\LeaveCredit;
use App\Modules\HR\Models\LeaveRequest;
use App\Modules\HR\Services\LeaveService;
use Filament\Actions\Testing\TestAction;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

class LeaveTest extends HrTestCase
{
    private function leave(): LeaveService
    {
        return app(LeaveService::class);
    }

    public function test_days_count_working_days_only(): void
    {
        $this->assertSame(5.0, $this->leave()->countDays('2026-11-23', '2026-11-29')); // Mon..Sun
        $this->assertSame(0.5, $this->leave()->countDays('2026-11-24', '2026-11-24', halfDay: true));
        $this->assertSame(0.0, $this->leave()->countDays('2026-11-28', '2026-11-29')); // weekend
    }

    public function test_balance_tracks_pending_and_approved_and_blocks_overdraw(): void
    {
        $this->travelTo('2026-01-05');
        $employee = $this->hire();
        $sl = $this->leaveType('SL');
        $approver = $this->userWithRole('hr_officer');

        $first = $this->leave()->file($employee, $sl, '2026-02-02', '2026-02-06'); // 5 days
        $this->leave()->approve($first, $approver);
        $this->leave()->file($employee, $sl, '2026-03-02', '2026-03-13');           // 10 days pending

        $this->assertSame(['credits' => 15.0, 'used' => 5.0, 'pending' => 10.0, 'available' => 0.0],
            $this->leave()->balance($employee, $sl, 2026));

        try {
            $this->leave()->file($employee, $sl, '2026-04-01', '2026-04-01');
            $this->fail('Should not allow filing beyond the balance');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('leave_type_id', $e->errors());
        }
    }

    public function test_employee_credit_adjustment_replaces_the_default(): void
    {
        $employee = $this->hire();
        $vl = $this->leaveType('VL');
        LeaveCredit::query()->create(['employee_id' => $employee->id, 'leave_type_id' => $vl->id, 'year' => 2026, 'credits' => 7.5]);

        $this->assertSame(7.5, $this->leave()->balance($employee, $vl, 2026)['credits']);
        $this->assertSame(15.0, $this->leave()->balance($employee, $vl, 2027)['credits']);
    }

    public function test_leave_without_pay_has_no_limit(): void
    {
        $employee = $this->hire();

        $request = $this->leave()->file($employee, $this->leaveType('LWOP'), '2026-05-04', '2026-06-30');

        $this->assertSame('42.00', $request->days);
        $this->assertNull($this->leave()->balance($employee, $this->leaveType('LWOP'), 2026)['available']);
    }

    public function test_overlapping_and_invalid_requests_are_rejected(): void
    {
        $employee = $this->hire();
        $vl = $this->leaveType('VL');
        $this->leave()->file($employee, $vl, '2026-07-06', '2026-07-08');

        foreach ([
            ['2026-07-08', '2026-07-09', false, 'starts_on'],   // overlap
            ['2026-07-10', '2026-07-09', false, 'ends_on'],     // end before start
            ['2026-12-31', '2027-01-04', false, 'ends_on'],     // crosses years
            ['2026-07-13', '2026-07-14', true, 'half_day'],     // half day over two dates
            ['2026-07-11', '2026-07-12', false, 'starts_on'],   // weekend only
        ] as [$start, $end, $half, $field]) {
            try {
                $this->leave()->file($employee, $vl, $start, $end, $half);
                $this->fail("{$start} to {$end} should be rejected");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey($field, $e->errors(), "{$start} to {$end}");
            }
        }
    }

    public function test_approver_approves_and_rejects_from_the_list_but_not_their_own(): void
    {
        $head = $this->userWithRole('school_head');
        $headEmployee = $this->hire(['user_id' => $head->id, 'first_name' => 'Head']);
        $teacher = $this->hire(['first_name' => 'Teach']);
        $vl = $this->leaveType('VL');

        $theirs = $this->leave()->file($teacher, $vl, '2026-08-03', '2026-08-04');
        $other = $this->leave()->file($teacher, $vl, '2026-08-10', '2026-08-10');
        $own = $this->leave()->file($headEmployee, $vl, '2026-08-03', '2026-08-03');

        $this->actingAs($head);
        Livewire::test(ManageLeaveRequests::class)
            ->callAction(TestAction::make('approve')->table($theirs), data: ['remarks' => 'OK'])
            ->callAction(TestAction::make('reject')->table($other), data: ['remarks' => 'Exam week'])
            ->assertActionHidden(TestAction::make('approve')->table($own));

        $this->assertSame(LeaveStatus::Approved, $theirs->fresh()->status);
        $this->assertSame($head->id, $theirs->fresh()->reviewed_by);
        $this->assertSame(LeaveStatus::Rejected, $other->fresh()->status);
        $this->assertSame(LeaveStatus::Pending, $own->fresh()->status);
    }

    public function test_staff_file_their_own_leave_and_see_only_their_own(): void
    {
        $teacherUser = $this->userWithRole('teacher');
        $me = $this->hire(['user_id' => $teacherUser->id, 'first_name' => 'Me']);
        $someoneElse = $this->hire(['first_name' => 'Other']);
        $othersLeave = $this->leave()->file($someoneElse, $this->leaveType('VL'), '2026-09-07', '2026-09-07');

        $this->actingAs($teacherUser);
        Livewire::test(ManageLeaveRequests::class, ['activeTab' => 'all'])
            ->assertCanNotSeeTableRecords([$othersLeave])
            ->callAction('create', data: [
                'leave_type_id' => $this->leaveType('SL')->id, 'starts_on' => '2026-09-14', 'ends_on' => '2026-09-15', 'reason' => 'Flu',
            ])
            ->assertHasNoActionErrors();

        $mine = LeaveRequest::query()->where('employee_id', $me->id)->sole();
        $this->assertSame('2.00', $mine->days);
        $this->assertSame($teacherUser->id, $mine->filed_by);
        $this->assertSame(LeaveStatus::Pending, $mine->status);
    }

    public function test_staff_without_employee_record_cannot_open_leave(): void
    {
        $this->actingAs($this->userWithRole('teacher'));

        $this->get(\App\Modules\HR\Filament\Resources\LeaveRequests\LeaveRequestResource::getUrl('index'))->assertForbidden();
    }
}
