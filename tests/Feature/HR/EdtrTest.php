<?php

namespace Tests\Feature\HR;

use App\Modules\HR\Enums\EdtrScheduleType;
use App\Modules\HR\Filament\Pages\Edtr;
use App\Modules\HR\Filament\Resources\AttendanceLogs\AttendanceLogResource;
use App\Modules\HR\Models\AttendanceLog;
use App\Modules\HR\Models\EdtrHoliday;
use App\Modules\HR\Models\EdtrHolidayGroup;
use App\Modules\HR\Models\EdtrSetting;
use App\Modules\HR\Models\EdtrWorkSchedule;
use App\Modules\HR\Services\AttendanceService;
use App\Modules\Payroll\Filament\Resources\Overtimes\OvertimeResource;
use App\Modules\Payroll\Models\Overtime;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

class EdtrTest extends HrTestCase
{
    public function test_edtr_sidebar_contains_five_collapsible_sections_with_plain_links(): void
    {
        $this->actingAs($this->userWithRole('super_admin'));

        $response = $this->get(Edtr::getUrl(['screen' => 'working-hours']))
            ->assertOk()
            ->assertDontSee('Multiple Working Hours');
        $document = new DOMDocument;
        $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $sidebar = new DOMXPath($document);
        $sections = $sidebar->query('//li[@data-group-label="Edtr"]/ul/li[@data-edtr-section]/details');

        $this->assertCount(5, $sections);
        $this->assertTrue($sections->item(0)->hasAttribute('open'));
        $this->assertFalse($sections->item(1)->hasAttribute('open'));
        $this->assertSame('Working Hours Management', $sidebar->query('./summary', $sections->item(0))->item(0)->getAttribute('aria-label'));
        $this->assertSame('DTR Operations', $sidebar->query('./summary', $sections->item(1))->item(0)->getAttribute('aria-label'));
        $this->assertSame('DTR Zoning', $sidebar->query('./summary', $sections->item(2))->item(0)->getAttribute('aria-label'));
        $this->assertSame('Overtime Management', $sidebar->query('./summary', $sections->item(3))->item(0)->getAttribute('aria-label'));
        $this->assertSame('Statistics & Reports', $sidebar->query('./summary', $sections->item(4))->item(0)->getAttribute('aria-label'));
        $this->assertCount(1, $sidebar->query('./ul/li/a[@aria-current="page"]', $sections->item(0)));
        $this->assertCount(0, $sidebar->query('//li[@data-group-label="Edtr"]//*[contains(@class, "fi-sidebar-item-grouped-border")]'));

        $this->get(Edtr::getUrl(['screen' => 'multiple-hours']))
            ->assertRedirect(Edtr::getUrl(['screen' => 'working-hours']));
    }

    public function test_overtime_management_opens_payroll_records_with_the_existing_permissions(): void
    {
        $this->actingAs($this->userWithRole('payroll_officer'));
        $employee = $this->hire();
        Overtime::query()->create(['employee_id' => $employee->id, 'work_date' => '2026-12-14', 'hours' => 2, 'reason' => 'School program']);
        $url = OvertimeResource::getUrl('index');

        $response = $this->get($url)->assertOk()->assertSee(['School program', 'Add overtime']);
        $document = new DOMDocument;
        $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $sidebar = new DOMXPath($document);
        $section = $sidebar->query('//li[@data-group-label="Edtr"]//details[@open and summary[@aria-label="Overtime Management"]]')->item(0);

        $this->assertNotNull($section);
        $this->assertSame($url, $sidebar->query('./ul/li/a[@aria-current="page"]', $section)->item(0)->getAttribute('href'));
        $this->assertSame($url, $sidebar->query('//li[@data-group-label="Payroll"]//a[@aria-current="page"]')->item(0)->getAttribute('href'));
    }

    public function test_edtr_screens_are_accessible_only_to_hr_staff_who_can_manage_attendance_and_employees(): void
    {
        $this->actingAs($this->userWithRole('hr_officer'));
        $this->get(Edtr::getUrl())->assertOk()->assertDontSeeHtml('aria-label="Overtime Management"');
        $this->get(OvertimeResource::getUrl('index'))->assertForbidden();

        foreach (Edtr::SCREENS as $screens) {
            foreach ($screens as $screen => $title) {
                $response = $this->get(Edtr::getUrl(['screen' => $screen]));
                if ($screen === 'adjust-punches') {
                    $response->assertRedirect(AttendanceLogResource::getUrl('index'));
                } else {
                    $response->assertOk()->assertSee($title);
                }
            }
        }
        $this->get(Edtr::getUrl(['screen' => 'unlisted']))->assertNotFound();

        $this->actingAs($this->userWithRole('payroll_officer'));
        $this->get(Edtr::getUrl())->assertForbidden();
        $this->get(AttendanceLogResource::getUrl('index'))->assertOk();
    }

    public function test_regular_and_bulk_schedules_apply_to_employee_attendance_by_date(): void
    {
        $this->actingAs($this->userWithRole('hr_officer'));
        $ana = $this->hire();
        $ben = $this->hire(['first_name' => 'Ben']);
        $regular = ['starts_on' => '2026-11-01', 'time_in' => '08:00', 'time_out' => '18:00'];

        Livewire::withQueryParams(['screen' => 'regular-hours'])->test(Edtr::class)
            ->callTableAction('create', data: $regular)->assertHasNoTableActionErrors();
        Livewire::withQueryParams(['screen' => 'working-hours'])->test(Edtr::class)
            ->callTableAction('employeesDate', data: [
                'employee_ids' => [$ana->id, $ben->id], 'starts_on' => '2026-11-02',
                'time_in' => '09:00:00', 'time_out' => '17:00:00',
            ])->assertHasNoTableActionErrors();
        $this->assertCount(3, EdtrWorkSchedule::all());

        Livewire::withQueryParams(['screen' => 'working-hours'])->test(Edtr::class)
            ->callTableAction('employeeDate', data: ['employee_id' => $ana->id, 'starts_on' => '2026-11-03',
                'time_in' => '09:30:00', 'time_out' => '18:00:00'])
            ->assertHasNoTableActionErrors();

        EdtrSetting::query()->create(['section' => 'dtr-settings', 'values' => ['grace_minutes' => 5]]);
        EdtrSetting::query()->create(['section' => 'without-grace', 'values' => ['employee_ids' => [$ana->id]]]);
        EdtrSetting::query()->create(['section' => 'rest-days', 'values' => ['days' => [7]]]);
        $attendance = app(AttendanceService::class);
        $this->assertSame(0, $attendance->record($ben, '2026-11-01', '09:10', '16:45')->minutes_undertime);
        $this->assertSame(5, $attendance->record($ben, '2026-11-02', '09:10', '16:45')->minutes_late);
        $this->assertSame(10, $attendance->record($ana, '2026-11-02', '09:10', '16:45')->minutes_late);
        $this->assertSame(10, $attendance->record($ana, '2026-11-03', '09:40', '17:00')->minutes_late);
        $this->assertSame(60, $attendance->record($ana, '2026-11-04', '08:10', '17:00')->minutes_undertime);

        $schoolWide = EdtrWorkSchedule::query()->whereNull('employee_id')->sole();
        Livewire::withQueryParams(['screen' => 'view-working-hours'])->test(Edtr::class)
            ->callTableAction('delete', $schoolWide)->assertHasNoTableActionErrors();
        $this->assertSoftDeleted($schoolWide);
    }

    public function test_set_working_hours_supports_weekday_and_specific_date_assignments(): void
    {
        $this->actingAs($this->userWithRole('hr_officer'));
        $ana = $this->hire();
        $ben = $this->hire(['first_name' => 'Ben']);
        $page = Livewire::withQueryParams(['screen' => 'working-hours'])->test(Edtr::class)
            ->assertSee('Standard hours are 8:00 AM–6:00 PM');

        $page->callTableAction('employeeDate', data: [
            'employee_id' => $ana->id, 'starts_on' => '2026-11-02', 'time_in' => '10:00', 'time_out' => '19:00',
        ])->assertHasNoTableActionErrors();
        $page->callTableAction('employeeWeekdays', data: [
            'employee_id' => $ana->id, 'weekdays' => [1, 3], 'starts_on' => '2026-11-02',
            'ends_on' => '2026-11-13', 'time_in' => '09:00', 'time_out' => '17:00',
        ])->assertHasNoTableActionErrors();
        $page->callTableAction('employeesWeekdays', data: [
            'employee_ids' => [$ana->id, $ben->id], 'weekdays' => [2], 'starts_on' => '2026-11-02',
            'time_in' => '08:30', 'time_out' => '18:30',
        ])->assertHasNoTableActionErrors();
        $page->callTableAction('employeesDate', data: [
            'employee_ids' => [$ana->id, $ben->id], 'starts_on' => '2026-11-05', 'time_in' => '08:00', 'time_out' => '16:00',
        ])->assertHasNoTableActionErrors();
        $this->assertDatabaseCount('edtr_work_schedules', 7);

        $attendance = app(AttendanceService::class);
        $this->assertSame(60, $attendance->record($ana, '2026-11-02', '10:00', '18:00')->minutes_undertime);
        $this->assertSame(30, $attendance->record($ben, '2026-11-03', '09:00', '18:30')->minutes_late);
        $this->assertSame(0, $attendance->record($ana, '2026-11-04', '09:00', '17:00')->minutes_undertime);
        $this->assertSame(0, $attendance->record($ben, '2026-11-05', '08:00', '16:00')->minutes_undertime);
        $this->assertSame(60, $attendance->record($ben, '2026-11-06', '08:00', '17:00')->minutes_undertime);
        $this->assertSame(0, $attendance->record($ana, '2026-11-09', '09:00', '17:00')->minutes_undertime);
        $this->assertSame(60, $attendance->record($ana, '2026-11-16', '08:00', '17:00')->minutes_undertime);

        $specificDate = EdtrWorkSchedule::query()->where('employee_id', $ben->id)->whereNull('weekday')->sole();
        $page->set('data.show_history', true)
            ->callTableAction('edit', $specificDate, data: ['starts_on' => '2026-11-06'])
            ->assertHasNoTableActionErrors();
        $this->assertSame('2026-11-06', $specificDate->refresh()->ends_on->toDateString());
    }

    public function test_employee_schedule_setup_shows_the_profile_and_manages_schedule_types_and_history(): void
    {
        $this->travelTo(Carbon::parse('2026-12-09 09:00'));
        $this->actingAs($this->userWithRole('hr_officer'));
        $ana = $this->hire(['college' => 'College of Education']);

        Livewire::withQueryParams(['screen' => 'regular-hours'])->test(Edtr::class)
            ->callTableAction('create', data: ['starts_on' => '2026-11-01', 'time_in' => '08:15', 'time_out' => '17:30'])
            ->assertHasNoTableActionErrors();

        $page = Livewire::withQueryParams(['screen' => 'working-hours'])->test(Edtr::class)
            ->set('data.employee_id', $ana->id)->assertSee($ana->full_name)
            ->assertSee('Regular')->assertSee('Teacher I')->assertSee('College of Education');
        $page->callTableAction('employeeWeekdays', data: [
            'schedule_type' => 'regular', 'weekdays' => [1], 'starts_on' => '2026-11-02',
        ])->assertHasNoTableActionErrors();
        $regular = EdtrWorkSchedule::query()->where('employee_id', $ana->id)->sole();
        $this->assertSame(EdtrScheduleType::Regular, $regular->schedule_type);
        $this->assertNull($regular->time_in);

        $page->callTableAction('employeeWeekdays', data: [
            'schedule_type' => 'flexible', 'weekdays' => [1, 6], 'starts_on' => '2026-12-07',
            'time_in' => '09:00', 'time_out' => '10:00', 'required_hours' => 8,
            'no_break' => false, 'break_starts_at' => '12:00', 'break_ends_at' => '13:00', 'close_previous' => true,
        ])->assertHasNoTableActionErrors();
        $this->assertSame('2026-12-06', $regular->refresh()->ends_on->toDateString());
        $saturday = EdtrWorkSchedule::query()->where('employee_id', $ana->id)->where('weekday', 6)->sole();
        $this->assertSame([EdtrScheduleType::Flexible, 480, '12:00:00', '13:00:00'], [
            $saturday->schedule_type, $saturday->required_minutes, $saturday->break_starts_at, $saturday->break_ends_at,
        ]);
        $page->assertCanSeeTableRecords([$saturday])->assertCanNotSeeTableRecords([$regular])
            ->set('data.show_history', true)->assertCanSeeTableRecords([$regular]);

        $page->callTableAction('employeeDate', data: ['schedule_type' => 'non_dtr', 'starts_on' => '2026-12-08'])
            ->assertHasNoTableActionErrors();
        $attendance = app(AttendanceService::class);
        $this->assertSame(30, $attendance->record($ana, '2026-11-23', '08:15', '17:00')->minutes_undertime);
        $flexible = $attendance->record($ana, '2026-12-07', '10:15', '18:15');
        $this->assertSame([15, 60], [$flexible->minutes_late, $flexible->minutes_undertime]);
        $exempt = $attendance->record($ana, '2026-12-08', '11:00', null);
        $this->assertSame([0, 0, null], [$exempt->minutes_late, $exempt->minutes_undertime, $exempt->remarks]);

        $page->callTableAction('closeSchedule', $saturday, data: ['ends_on' => '2026-12-12'])
            ->assertHasNoTableActionErrors();
        $this->assertSame('2026-12-12', $saturday->refresh()->ends_on->toDateString());
        $page->callTableAction('delete', $saturday)->assertHasNoTableActionErrors();
        $this->assertSoftDeleted($saturday);
    }

    public function test_holidays_can_be_grouped_copied_and_flagged_for_attendance_follow_up(): void
    {
        $this->actingAs($this->userWithRole('hr_officer'));
        $employee = $this->hire();

        Livewire::withQueryParams(['screen' => 'holiday-grouping'])->test(Edtr::class)
            ->callTableAction('create', data: ['name' => 'School holidays'])->assertHasNoTableActionErrors();
        Livewire::withQueryParams(['screen' => 'holidays'])->test(Edtr::class)
            ->fillForm(['holiday_date' => '2026-11-30', 'name' => 'School holiday',
                'group_id' => EdtrHolidayGroup::query()->sole()->id])->call('saveHolidayRange')->assertHasNoFormErrors();
        $holiday = EdtrHoliday::query()->sole();

        Livewire::withQueryParams(['screen' => 'holiday-restrictions'])->test(Edtr::class)
            ->callTableAction('edit', $holiday, data: ['restrict_dtr' => true])->assertHasNoTableActionErrors();
        $this->assertTrue($holiday->refresh()->restrict_dtr);

        $copy = Livewire::withQueryParams(['screen' => 'copy-holidays'])->test(Edtr::class)
            ->set('data.from_year', 2026)->set('data.to_year', 2027);
        $copy->callAction('apply')->assertHasNoErrors();
        $copy->callAction('apply')->assertHasNoErrors();
        $this->assertDatabaseCount('edtr_holidays', 2);
        $this->assertDatabaseHas('edtr_holidays', ['holiday_date' => '2027-11-30', 'restrict_dtr' => true]);

        $attendance = app(AttendanceService::class);
        $normalDate = $attendance->record($employee, '2026-11-27', '08:00', '17:00');
        $restrictedDate = $attendance->record($employee, '2026-11-30', '08:00', '17:00');
        Livewire::withQueryParams(['screen' => 'restricted-dates'])->test(Edtr::class)
            ->assertCanSeeTableRecords([$restrictedDate])->assertCanNotSeeTableRecords([$normalDate]);
    }

    public function test_holiday_range_saves_both_endpoints_and_lists_and_prints_the_selected_year(): void
    {
        $this->travelTo(Carbon::parse('2026-11-30'));
        $this->actingAs($this->userWithRole('hr_officer'));
        $type = EdtrHolidayGroup::query()->create(['name' => 'Special Holiday']);

        $page = Livewire::withQueryParams(['screen' => 'holidays'])->test(Edtr::class)
            ->assertSee(['Holiday Maintenance', 'View holidays for', 'From', 'To', 'Type of holiday', 'List of Holidays', 'Print Holidays'])
            ->fillForm([
                'name' => 'New Year Break', 'holiday_date' => '2026-12-30', 'holiday_through' => '2027-01-02',
                'group_id' => $type->id, 'restrict_dtr' => true,
            ])->call('saveHolidayRange')->assertHasNoFormErrors()->assertNotified('4 holiday dates saved');

        $holidays = EdtrHoliday::query()->orderBy('holiday_date')->get();
        $this->assertSame(['2026-12-30', '2026-12-31', '2027-01-01', '2027-01-02'], $holidays->map->holiday_date->map->toDateString()->all());
        $this->assertTrue($holidays->every(fn (EdtrHoliday $holiday): bool => $holiday->group_id === $type->id && $holiday->restrict_dtr));
        $page->assertCanSeeTableRecords($holidays->take(2))->assertCanNotSeeTableRecords($holidays->skip(2))
            ->set('data.holiday_year', 2027)->assertSet('holidayYear', 2027)
            ->assertCanSeeTableRecords($holidays->skip(2))->assertCanNotSeeTableRecords($holidays->take(2))
            ->assertSee(route('documents.holidays', ['year' => 2027]), escape: false);
        $page->callTableAction('edit', $holidays->last(), data: ['name' => 'Extended break'])->assertHasNoTableActionErrors();
        $this->assertDatabaseHas('edtr_holidays', ['holiday_date' => '2027-01-01', 'name' => 'New Year Break']);

        $print = route('documents.holidays', ['year' => 2027]);
        $this->get($print)->assertOk()
            ->assertSeeInOrder(['List of Holidays', '2027', 'New Year Break', 'Jan 1, 2027', 'Special Holiday', 'Extended break', 'Jan 2, 2027'])
            ->assertDontSee('Dec 31, 2026');
        $this->actingAs($this->userWithRole('cashier'))->get($print)->assertForbidden();
    }

    public function test_reversed_and_overlapping_holiday_ranges_create_no_partial_entries(): void
    {
        $this->actingAs($this->userWithRole('hr_officer'));
        $holiday = EdtrHoliday::query()->create(['holiday_date' => '2026-12-25', 'name' => 'Existing holiday']);

        $page = Livewire::withQueryParams(['screen' => 'holidays'])->test(Edtr::class)
            ->fillForm(['name' => 'School break', 'holiday_date' => '2026-12-26', 'holiday_through' => '2026-12-24'])
            ->call('saveHolidayRange')->assertHasFormErrors(['holiday_through' => 'after_or_equal'])
            ->fillForm(['holiday_date' => '2026-12-24', 'holiday_through' => '2026-12-26'])
            ->call('saveHolidayRange')->assertHasFormErrors(['holiday_date']);

        $holiday->delete();
        $page->call('saveHolidayRange')->assertHasFormErrors(['holiday_date']);
        $this->assertDatabaseCount('edtr_holidays', 1);
        $this->assertSoftDeleted($holiday);
    }

    public function test_awol_and_undertime_corrections_appear_on_the_authorized_printout(): void
    {
        $this->actingAs($this->userWithRole('hr_officer'));
        $employee = $this->hire();
        Livewire::withQueryParams(['screen' => 'move-awol'])->test(Edtr::class)
            ->callTableAction('recordAwol', data: ['employee_id' => $employee->id, 'work_date' => '2026-11-20', 'reason' => 'Verified absence'])
            ->assertHasNoTableActionErrors();
        $log = AttendanceLog::query()->sole();
        $this->assertSame('awol', $log->exception_status);

        Livewire::withQueryParams(['screen' => 'move-awol'])->test(Edtr::class)
            ->callTableAction('classifyAwol', $log, data: ['minutes_late' => 25, 'minutes_undertime' => 0, 'reason' => 'Verified late arrival'])
            ->assertHasNoTableActionErrors();
        Livewire::withQueryParams(['screen' => 'update-undertime'])->test(Edtr::class)
            ->callTableAction('updateUndertime', $log->refresh(), data: ['minutes_undertime' => 17, 'reason' => 'Verified early departure'])
            ->assertHasNoTableActionErrors();
        $this->assertSame(['adjusted', 17, 'manual'], [$log->refresh()->exception_status, $log->minutes_undertime, $log->source]);

        Livewire::withQueryParams(['screen' => 'cut-off'])->test(Edtr::class)
            ->set('data.from', '2026-11-16')->set('data.through', '2026-11-30')
            ->callAction('apply')->assertHasNoErrors();
        $url = route('documents.dtr', ['employee' => $employee, 'from' => '2026-11-16', 'through' => '2026-11-30']);
        Livewire::withQueryParams(['screen' => 'print-dtr'])->test(Edtr::class)
            ->assertSet('data.from', '2026-11-16')->set('data.employee_id', $employee->id)
            ->call('generateDtr')->assertHasNoErrors()->assertSee('DTR Summary')->assertSee($employee->employee_no);
        $this->get($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee($employee->employee_no)->assertSee('Reclassified AWOL')->assertSee('Verified early departure');

        $this->actingAs($this->userWithRole('cashier'));
        $this->get($url)->assertForbidden();
    }
}
