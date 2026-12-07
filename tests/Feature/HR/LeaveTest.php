<?php

namespace Tests\Feature\HR;

use App\Filament\Widgets\PendingLeaveWidget;
use App\Models\User;
use App\Modules\HR\Enums\EmploymentStatus;
use App\Modules\HR\Enums\LeaveStatus;
use App\Modules\HR\Filament\Pages\LeaveWorkflows;
use App\Modules\HR\Filament\Resources\LeaveRequests\LeaveRequestResource;
use App\Modules\HR\Filament\Resources\LeaveRequests\Pages\ManageLeaveRequests;
use App\Modules\HR\Filament\Resources\LeaveRequests\Pages\ManualLeaveUpdate;
use App\Modules\HR\Filament\Resources\LeaveTypes\LeaveTypeResource;
use App\Modules\HR\Models\LeaveCredit;
use App\Modules\HR\Models\LeaveInterval;
use App\Modules\HR\Models\LeaveRequest;
use App\Modules\HR\Models\LeaveType;
use App\Modules\HR\Models\Position;
use App\Modules\HR\Services\LeaveService;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\SchoolYear;
use DOMDocument;
use DOMXPath;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;

class LeaveTest extends HrTestCase
{
    private function leave(): LeaveService
    {
        return app(LeaveService::class);
    }

    private function leaveReviewer(string $title = 'HRD Director', string $role = 'hr_officer'): User
    {
        $user = $this->userWithRole($role);
        $position = Position::query()->firstOrCreate(['title' => $title]);
        $this->hire(['user_id' => $user->id], ['position_id' => $position->id]);

        return $user;
    }

    public function test_leave_menu_lists_the_authorized_pages_and_keeps_direct_settings_access(): void
    {
        $this->actingAs($this->userWithRole('hr_officer'));
        $response = $this->get(LeaveRequestResource::getUrl('index'))->assertOk();
        $document = new DOMDocument;
        $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $sidebar = new DOMXPath($document);
        $menu = $sidebar->query('//li[@data-group-label="HR"]/ul/li[@data-leave-section]/details[@open]')->item(0);

        $this->assertNotNull($menu);
        $this->assertSame('Leave Application', $sidebar->query('./summary', $menu)->item(0)->getAttribute('aria-label'));
        $labels = collect(iterator_to_array($sidebar->query('./ul/li/a', $menu)))->map(fn ($link) => trim($link->textContent))->all();
        $this->assertSame(['Leave Setting', 'Application', 'Leave Summary', 'Manual Leave Update', 'Apply Leave Credit', 'Start of Leave Interval'], $labels);
        $this->assertCount(0, $sidebar->query('.//*[contains(@class, "fi-sidebar-item-grouped-border")]', $menu));

        $this->get(LeaveRequestResource::getUrl('manual-update'))->assertOk();
        foreach (['summary', 'apply-credit', 'start-interval'] as $screen) {
            $this->get(LeaveWorkflows::getUrl(['screen' => $screen]))->assertOk();
        }
        $this->assertContains('Edtr', collect(Filament::getNavigationGroups())->map->getLabel()->all());

        $staff = User::factory()->create();
        $staff->givePermissionTo(['page.hr.leave_types', 'hr.view', 'hr.manage']);
        $this->actingAs($staff)->get(LeaveTypeResource::getUrl('index'))->assertOk()->assertSee('Leave Setting');
        $this->get(LeaveRequestResource::getUrl('index'))->assertForbidden();
    }

    public function test_staff_leave_menu_only_includes_application_and_summary(): void
    {
        $teacher = $this->userWithRole('teacher');
        $this->hire(['user_id' => $teacher->id]);
        $this->actingAs($teacher)->get(LeaveRequestResource::getUrl('index'))->assertOk()
            ->assertSee('Leave Summary')->assertDontSee('Apply Leave Credit');
        $this->get(LeaveRequestResource::getUrl('manual-update'))->assertForbidden();
        $this->get(LeaveWorkflows::getUrl(['screen' => 'apply-credit']))->assertForbidden();
        $this->get(LeaveWorkflows::getUrl(['screen' => 'start-interval']))->assertForbidden();
    }

    public function test_manual_leave_update_changes_only_the_selected_employee_type_and_year(): void
    {
        $user = $this->leaveReviewer();
        $employee = $this->hire(['college' => 'College of Education']);
        $someoneElse = $this->hire(['first_name' => 'Other']);
        $type = $this->leaveType('VL');
        LeaveType::query()->create(['name' => 'Study Leave', 'code' => 'STUDY', 'annual_credits' => 0, 'is_paid' => true]);
        $credit = LeaveCredit::query()->create([
            'employee_id' => $employee->id, 'leave_type_id' => $type->id, 'year' => 2026, 'credits' => 6, 'remarks' => 'Initial allocation',
        ]);
        $used = $this->leave()->file($employee, $type, '2026-12-07', '2026-12-07');
        $this->leave()->approve($used, $user);
        $pending = $this->leave()->file($employee, $type, '2026-12-08', '2026-12-08', halfDay: true);

        $this->actingAs($user);
        $page = Livewire::test(ManualLeaveUpdate::class)
            ->set('data.employee_id', $employee->id)->set('data.year', 2026)
            ->assertSee('College of Education')->assertDontSee('Study Leave')
            ->set('data.show_zero_credits', true)->assertSee('Study Leave')
            ->set('data.leave_type_id', $type->id)->assertSet('data.credits', 6.0)
            ->assertSee('Consumed')->assertSee('4.50');

        $page->set('data.credits', 4)->call('updateCredits')
            ->assertHasNoErrors()->assertNotified('Leave allocation updated')->assertSee('2.50');
        $this->assertSame('4.00', $credit->refresh()->credits);
        $this->assertSame('Initial allocation', $credit->remarks);
        $this->assertSame('1.00', $used->refresh()->days);
        $this->assertSame('0.50', $pending->refresh()->days);
        $this->assertSame(15.0, $this->leave()->credits($someoneElse, $type, 2026));
        $this->assertSame(15.0, $this->leave()->credits($employee, $type, 2027));
        $this->assertSame(15.0, $this->leave()->credits($employee, $this->leaveType('SL'), 2026));
    }

    public function test_application_can_correct_pending_leave_using_the_same_rules(): void
    {
        $user = $this->leaveReviewer();
        $employee = $this->hire();
        $type = $this->leaveType('VL');
        LeaveCredit::query()->create(['employee_id' => $employee->id, 'leave_type_id' => $type->id, 'year' => 2026, 'credits' => 2]);
        $pending = $this->leave()->file($employee, $type, '2026-12-07', '2026-12-08');
        $this->actingAs($user);

        Livewire::test(ManageLeaveRequests::class)->callTableAction('amendLeave', $pending, data: [
            'starts_on' => '2026-12-08', 'ends_on' => '2026-12-09', 'reason' => 'Corrected dates',
        ])->assertHasNoTableActionErrors()->assertNotified('Pending leave updated');
        $this->assertSame(['2026-12-08', '2026-12-09', '2.00', 'Corrected dates'], [
            $pending->refresh()->starts_on->toDateString(), $pending->ends_on->toDateString(), $pending->days, $pending->reason,
        ]);

        Livewire::test(ManageLeaveRequests::class)->callTableAction('amendLeave', $pending, data: ['ends_on' => '2026-12-10'])
            ->assertNotified('Leave update could not be saved');
        $this->assertSame('2026-12-09', $pending->refresh()->ends_on->toDateString());

        $approved = $this->leave()->approve($pending, $user);
        Livewire::test(ManageLeaveRequests::class, ['activeTab' => 'all'])
            ->assertActionHidden(TestAction::make('amendLeave')->table($approved));
    }

    public function test_leave_interval_selects_the_default_year_and_credits_feed_the_summary(): void
    {
        $hr = $this->userWithRole('hr_officer');
        $teacher = $this->userWithRole('teacher');
        $owner = $this->hire(['user_id' => $teacher->id]);
        $other = $this->hire(['first_name' => 'Other']);
        $type = $this->leaveType('VL');
        $this->actingAs($hr);

        Livewire::withQueryParams(['screen' => 'start-interval'])->test(LeaveWorkflows::class)
            ->set('data.year', 2027)->callAction('save')->assertHasNoErrors()->assertNotified('Leave interval started');
        $this->assertSame(2027, LeaveInterval::currentYear());

        $form = Livewire::withQueryParams(['screen' => 'apply-credit'])->test(LeaveWorkflows::class)
            ->assertSet('data.year', 2027)->set('data.employee_id', $owner->id)->set('data.leave_type_id', $type->id)
            ->set('data.credits', 7.25)->set('data.remarks', 'Prorated');
        $form->callAction('save')->assertHasNoErrors();
        $form->set('data.credits', 8.25)->callAction('save')->assertHasNoErrors();
        $this->assertSame('8.25', LeaveCredit::query()->sole()->credits);
        $this->assertSame(15.0, $this->leave()->credits($owner, $type, 2026));

        LeaveCredit::query()->create(['employee_id' => $other->id, 'leave_type_id' => $type->id, 'year' => 2027, 'credits' => 22.75]);
        $this->actingAs($teacher);
        Livewire::withQueryParams(['screen' => 'summary'])->test(LeaveWorkflows::class)
            ->assertSet('data.year', 2027)->assertSee('8.25')
            ->set('data.employee_id', $other->id)->assertSee('8.25')->assertDontSee('22.75');
    }

    public function test_days_count_working_days_only(): void
    {
        $this->assertSame(5.0, $this->leave()->countDays('2026-11-23', '2026-11-29')); // Mon..Sun
        $this->assertSame(0.5, $this->leave()->countDays('2026-11-24', '2026-11-24', halfDay: true));
        $this->assertSame(0.0, $this->leave()->countDays('2026-11-28', '2026-11-29')); // weekend
    }

    public function test_leave_year_resets_on_june_first_even_with_a_saved_default(): void
    {
        $this->travelTo('2026-05-31 23:59:59');
        $this->assertSame(2025, LeaveInterval::currentYear());
        LeaveInterval::start(2024);
        $this->assertSame(2024, LeaveInterval::currentYear());

        $this->travelTo('2026-06-01 00:00:00');
        $this->assertSame(2026, LeaveInterval::currentYear());
        LeaveInterval::start(2024);
        $this->assertSame(2024, LeaveInterval::currentYear());
    }

    public function test_leave_usage_resets_in_june_and_counts_january_in_the_same_interval(): void
    {
        $employee = $this->hire();
        $type = $this->leaveType('VL');
        $hr = $this->leaveReviewer();
        $this->leave()->setCredits($employee, $type, 2025, ['credits' => 1]);
        $this->leave()->setCredits($employee, $type, 2026, ['credits' => 4]);
        $may = $this->leave()->file($employee, $type, '2026-05-29', '2026-05-29');
        $this->leave()->approve($may, $hr);
        $this->assertSame(0.0, $this->leave()->balance($employee, $type, 2025)['available']);
        $this->assertSame(4.0, $this->leave()->balance($employee, $type, 2026)['available']);

        $june = $this->leave()->file($employee, $type, '2026-06-01', '2026-06-01');
        $this->leave()->approve($june, $hr);
        $december = $this->leave()->file($employee, $type, '2026-12-31', '2027-01-04');
        $this->assertSame('3.00', $december->days);
        $this->assertSame(['credits' => 4.0, 'used' => 1.0, 'pending' => 3.0, 'available' => 0.0],
            $this->leave()->balance($employee, $type, 2026));
    }

    public function test_leave_saved_before_the_reset_change_counts_in_both_intervals(): void
    {
        $employee = $this->hire();
        $type = $this->leaveType('VL');
        $hr = $this->leaveReviewer();
        $legacy = $employee->leaveRequests()->create([
            'leave_type_id' => $type->id, 'starts_on' => '2026-05-29', 'ends_on' => '2026-06-02',
            'half_day' => false, 'days' => 3, 'status' => LeaveStatus::Pending,
        ]);

        $this->assertSame(1.0, $this->leave()->balance($employee, $type, 2025)['pending']);
        $this->assertSame(2.0, $this->leave()->balance($employee, $type, 2026)['pending']);
        $this->leave()->approve($legacy, $hr);
        $this->assertSame(1.0, $this->leave()->balance($employee, $type, 2025)['used']);
        $this->assertSame(2.0, $this->leave()->balance($employee, $type, 2026)['used']);
    }

    public function test_balance_tracks_pending_and_approved_and_blocks_overdraw(): void
    {
        $this->travelTo('2026-01-05');
        $employee = $this->hire();
        $sl = $this->leaveType('SL');
        $approver = $this->leaveReviewer();

        $first = $this->leave()->file($employee, $sl, '2026-02-02', '2026-02-06'); // 5 days
        $this->leave()->approve($first, $approver);
        $this->leave()->file($employee, $sl, '2026-03-02', '2026-03-13');           // 10 days pending

        $this->assertSame(['credits' => 15.0, 'used' => 5.0, 'pending' => 10.0, 'available' => 0.0],
            $this->leave()->balance($employee, $sl, 2025));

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

        $request = $this->leave()->file($employee, $this->leaveType('LWOP'), '2026-06-01', '2026-07-28');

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
            ['2026-05-29', '2026-06-01', false, 'ends_on'],     // crosses the June reset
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

    public function test_approver_can_review_their_own_leave_and_other_applications_from_the_list(): void
    {
        $reviewer = $this->leaveReviewer('HRD Administrative Assistant', 'super_admin');
        $teacher = $this->hire(['first_name' => 'Teach']);
        $vl = $this->leaveType('VL');

        $theirs = $this->leave()->file($teacher, $vl, '2026-08-03', '2026-08-04');
        $other = $this->leave()->file($teacher, $vl, '2026-08-10', '2026-08-10');
        $own = $this->leave()->file($reviewer->employee, $vl, '2026-08-03', '2026-08-03');
        $ownOther = $this->leave()->file($reviewer->employee, $vl, '2026-08-10', '2026-08-10');

        $this->actingAs($reviewer);
        Livewire::test(ManageLeaveRequests::class)
            ->assertActionVisible(TestAction::make('approve')->table($own))
            ->assertActionVisible(TestAction::make('reject')->table($own))
            ->callAction(TestAction::make('approve')->table($theirs), data: ['remarks' => 'OK'])
            ->callAction(TestAction::make('reject')->table($other), data: ['remarks' => 'Exam week'])
            ->callAction(TestAction::make('approve')->table($own))
            ->callAction(TestAction::make('reject')->table($ownOther), data: ['remarks' => 'Schedule changed'])
            ->assertHasNoActionErrors();

        $this->assertSame(LeaveStatus::Approved, $theirs->fresh()->status);
        $this->assertSame($reviewer->id, $theirs->fresh()->reviewed_by);
        $this->assertSame(LeaveStatus::Rejected, $other->fresh()->status);
        $this->assertSame(LeaveStatus::Approved, $own->refresh()->status);
        $this->assertSame($reviewer->id, $own->reviewed_by);
        $this->assertSame(LeaveStatus::Rejected, $ownOther->refresh()->status);
        $this->assertSame($reviewer->id, $ownOther->reviewed_by);
    }

    public function test_each_named_hrd_position_can_decide_leave_with_approval_access(): void
    {
        $employee = $this->hire();
        $type = $this->leaveType('VL');

        foreach (['HRD Clerk', 'HRD Administrative Assistant', 'HRD Director'] as $offset => $title) {
            $reviewer = $this->leaveReviewer($title);
            $date = '2026-12-0'.(7 + $offset);
            $leave = $this->leave()->file($employee, $type, $date, $date);
            $this->actingAs($reviewer);

            $this->assertTrue($reviewer->can('approve', $leave));
            $this->assertTrue($reviewer->can('reject', $leave));
            $this->assertTrue(PendingLeaveWidget::canView());
            $decision = $offset === 1
                ? $this->leave()->reject($leave, $reviewer, 'Reviewed')
                : $this->leave()->approve($leave, $reviewer);
            $this->assertSame($offset === 1 ? LeaveStatus::Rejected : LeaveStatus::Approved, $decision->status);
            $this->assertSame($reviewer->id, $decision->reviewed_by);
        }
    }

    public function test_leave_decisions_are_blocked_without_both_the_position_and_approval_access(): void
    {
        $employee = $this->hire();
        $leave = $this->leave()->file($employee, $this->leaveType('VL'), '2026-12-08', '2026-12-08');
        $otherPosition = $this->leaveReviewer('HRD Clerk II');
        $superAdmin = $this->userWithRole('super_admin');
        $withoutApprovalAccess = $this->leaveReviewer('HRD Clerk', 'teacher');

        foreach ([$otherPosition, $superAdmin, $withoutApprovalAccess] as $actor) {
            $this->assertFalse($actor->can('approve', $leave));
            $this->assertFalse($actor->can('reject', $leave));

            foreach (['approve', 'reject'] as $action) {
                try {
                    $this->leave()->{$action}($leave, $actor, 'Attempted decision');
                    $this->fail("{$action} should be blocked for this account.");
                } catch (HttpException $exception) {
                    $this->assertSame(403, $exception->getStatusCode());
                }
            }
        }

        $this->actingAs($superAdmin);
        Livewire::test(ManageLeaveRequests::class)
            ->assertActionHidden(TestAction::make('approve')->table($leave))
            ->assertActionHidden(TestAction::make('reject')->table($leave));
        $this->assertFalse(PendingLeaveWidget::canView());
        $this->assertSame(LeaveStatus::Pending, $leave->refresh()->status);
    }

    public function test_staff_file_their_own_leave_and_see_only_their_own(): void
    {
        $teacherUser = $this->userWithRole('teacher');
        $me = $this->hire(['user_id' => $teacherUser->id, 'first_name' => 'Me', 'address' => 'Home address', 'contact_no' => '555-0101']);
        $someoneElse = $this->hire(['first_name' => 'Other']);
        $othersLeave = $this->leave()->file($someoneElse, $this->leaveType('VL'), '2026-09-07', '2026-09-07');
        $schoolYear = SchoolYear::query()->create(['name' => '2026–2027', 'starts_on' => '2026-06-01', 'ends_on' => '2027-05-31']);
        $schoolYear->terms()->create(['type' => TermType::FirstSemester, 'starts_on' => '2026-06-01', 'ends_on' => '2026-10-31']);

        $this->actingAs($teacherUser);
        Livewire::test(ManageLeaveRequests::class, ['activeTab' => 'all'])
            ->assertCanNotSeeTableRecords([$othersLeave])
            ->assertSee('Available Leave')->assertSee('Contact info while on leave')
            ->assertSet('application.leave_address', 'Home address')->assertSet('application.leave_phone', '555-0101')
            ->set('application.employee_id', $someoneElse->id)
            ->set('application.leave_type_id', $this->leaveType('SL')->id)
            ->set('application.starts_on', '2026-09-14')->set('application.ends_on', '2026-09-15')
            ->assertSee('1st Semester')
            ->set('application.reason', 'Flu')->set('application.leave_address', 'Address while away')
            ->set('application.leave_mobile', '555-0102')->call('fileApplication')
            ->assertHasNoErrors()->assertNotified('Leave filed for approval');

        $mine = LeaveRequest::query()->where('employee_id', $me->id)->sole();
        $this->assertSame('2.00', $mine->days);
        $this->assertSame($teacherUser->id, $mine->filed_by);
        $this->assertSame(LeaveStatus::Pending, $mine->status);
        $this->assertSame(['Address while away', '555-0101', '555-0102'], [$mine->leave_address, $mine->leave_phone, $mine->leave_mobile]);
    }

    public function test_staff_without_employee_record_cannot_open_leave(): void
    {
        $this->actingAs($this->userWithRole('teacher'));

        $this->get(LeaveRequestResource::getUrl('index'))->assertForbidden();
    }

    public function test_staff_see_only_their_applicable_parental_leave_in_application_and_summary(): void
    {
        foreach ([
            ['female', 'Maternity Leave', 'Paternity Leave'],
            ['male', 'Paternity Leave', 'Maternity Leave'],
        ] as [$sex, $eligible, $ineligible]) {
            $staff = $this->userWithRole('teacher');
            $this->hire(['user_id' => $staff->id, 'sex' => $sex]);
            $this->actingAs($staff);

            Livewire::test(ManageLeaveRequests::class)
                ->assertSee($eligible)->assertDontSee($ineligible);
            Livewire::withQueryParams(['screen' => 'summary'])->test(LeaveWorkflows::class)
                ->assertSee($eligible)->assertDontSee($ineligible);
        }
    }

    public function test_hr_parental_leave_options_follow_the_selected_employee_and_reject_ineligible_filing(): void
    {
        $female = $this->hire();
        $male = $this->hire(['sex' => 'male']);
        $maternity = $this->leaveType('ML');
        $paternity = $this->leaveType('PL');
        $this->actingAs($this->userWithRole('hr_officer'));

        Livewire::test(ManageLeaveRequests::class)
            ->set('application.employee_id', $female->id)
            ->assertFormFieldExists('leave_type_id', 'applicationForm', fn ($field): bool => isset($field->getOptions()[$maternity->id])
                && ! isset($field->getOptions()[$paternity->id]))
            ->set('application.leave_type_id', $maternity->id)
            ->set('application.employee_id', $male->id)
            ->assertSet('application.leave_type_id', null)
            ->assertFormFieldExists('leave_type_id', 'applicationForm', fn ($field): bool => isset($field->getOptions()[$paternity->id])
                && ! isset($field->getOptions()[$maternity->id]))
            ->set('application.leave_type_id', $maternity->id)
            ->set('application.starts_on', '2026-12-08')->set('application.ends_on', '2026-12-08')
            ->call('fileApplication')->assertHasErrors('application.leave_type_id');

        $this->assertDatabaseCount('leave_requests', 0);
    }

    public function test_approval_rechecks_parental_leave_eligibility(): void
    {
        $employee = $this->hire();
        $hr = $this->leaveReviewer();
        $request = $this->leave()->file($employee, $this->leaveType('ML'), '2026-12-08', '2026-12-08');
        $employee->update(['sex' => 'male']);

        try {
            $this->leave()->approve($request, $hr);
            $this->fail('Ineligible parental leave should not be approved.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('leave_type_id', $exception->errors());
        }
        $this->assertSame(LeaveStatus::Pending, $request->refresh()->status);
    }

    public function test_probationary_staff_can_view_leave_but_cannot_file_until_regularized(): void
    {
        $teacher = $this->userWithRole('teacher');
        $employee = $this->hire(['user_id' => $teacher->id], ['employment_status' => EmploymentStatus::Probationary]);
        $this->actingAs($teacher);

        Livewire::test(ManageLeaveRequests::class)
            ->assertSee('Probationary employees cannot apply for leave.')
            ->assertDontSee('File Leave')
            ->call('fileApplication')->assertForbidden();
        $this->assertDatabaseCount('leave_requests', 0);

        $employee->update(['employment_status' => EmploymentStatus::Regular]);
        $this->actingAs($teacher->fresh());
        Livewire::test(ManageLeaveRequests::class)
            ->assertSee('File Leave')
            ->set('application.leave_type_id', $this->leaveType('VL')->id)
            ->set('application.starts_on', '2026-12-08')
            ->set('application.ends_on', '2026-12-08')
            ->call('fileApplication')->assertHasNoErrors()->assertNotified('Leave filed for approval');
        $this->assertSame($employee->id, LeaveRequest::query()->sole()->employee_id);
    }

    public function test_hr_cannot_file_for_a_probationary_employee_even_for_unpaid_leave(): void
    {
        $hr = $this->userWithRole('hr_officer');
        $employee = $this->hire([], ['employment_status' => EmploymentStatus::Probationary]);
        $type = $this->leaveType('LWOP');
        $this->actingAs($hr);

        Livewire::test(ManageLeaveRequests::class)
            ->set('application.employee_id', $employee->id)
            ->set('application.leave_type_id', $type->id)
            ->set('application.starts_on', '2026-12-08')
            ->set('application.ends_on', '2026-12-08')
            ->call('fileApplication')->assertHasErrors('application.employee_id');

        $this->assertDatabaseCount('leave_requests', 0);
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Probationary employees cannot apply for or use leave.');
        $this->leave()->file($employee, $type, '2026-12-08', '2026-12-08', by: $hr);
    }

    public function test_pending_leave_cannot_be_approved_if_the_employee_is_probationary(): void
    {
        $hr = $this->leaveReviewer();
        $employee = $this->hire();
        $leave = $this->leave()->file($employee, $this->leaveType('VL'), '2026-12-08', '2026-12-08');
        $employee->update(['employment_status' => EmploymentStatus::Probationary]);

        try {
            $this->leave()->approve($leave, $hr);
            $this->fail('Probationary leave should not be approved.');
        } catch (ValidationException $exception) {
            $this->assertSame(['Probationary employees cannot apply for or use leave.'], $exception->errors()['employee_id']);
        }
        $this->assertSame(LeaveStatus::Pending, $leave->refresh()->status);

        $this->actingAs($hr);
        Livewire::test(ManageLeaveRequests::class)
            ->assertActionHidden(TestAction::make('approve')->table($leave))
            ->assertActionHidden(TestAction::make('amendLeave')->table($leave))
            ->callAction(TestAction::make('reject')->table($leave), data: ['remarks' => 'Probationary tenure'])
            ->assertHasNoActionErrors();
        $this->assertSame(LeaveStatus::Rejected, $leave->refresh()->status);
    }

    public function test_hr_can_pick_an_employee_and_file_from_the_application_form(): void
    {
        $hr = $this->userWithRole('hr_officer');
        $employee = $this->hire(['address' => 'Employee address', 'contact_no' => '555-0110']);
        $this->actingAs($hr);

        Livewire::test(ManageLeaveRequests::class)
            ->set('application.employee_id', $employee->id)
            ->assertSee($employee->employee_no)
            ->assertSet('application.leave_address', 'Employee address')
            ->assertSet('application.leave_phone', '555-0110')
            ->set('application.leave_type_id', $this->leaveType('VL')->id)
            ->set('application.starts_on', '2026-12-08')->set('application.ends_on', '2026-12-08')
            ->set('application.half_day', true)
            ->call('fileApplication')->assertHasNoErrors()->assertNotified('Leave filed for approval');

        $leave = LeaveRequest::query()->sole();
        $this->assertSame([$employee->id, $hr->id, '0.50'], [$leave->employee_id, $leave->filed_by, $leave->days]);
    }
}
