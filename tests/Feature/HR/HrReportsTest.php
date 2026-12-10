<?php

namespace Tests\Feature\HR;

use App\Models\User;
use App\Modules\HR\Enums\CivilStatus;
use App\Modules\HR\Enums\EmploymentStatus;
use App\Modules\HR\Enums\HrReport;
use App\Modules\HR\Enums\LeaveStatus;
use App\Modules\HR\Enums\PersonnelScreen;
use App\Modules\HR\Filament\Pages\HrReports;
use App\Modules\HR\Filament\Pages\PersonnelMaintenance;
use App\Modules\HR\Filament\Resources\Employees\Pages\EditEmployee;
use App\Modules\HR\Models\Department;
use App\Modules\HR\Services\EmployeeService;
use App\Modules\HR\Services\HrReportService;
use App\Modules\Students\Enums\Sex;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

class HrReportsTest extends HrTestCase
{
    public function test_hr_report_menu_matches_the_reference_and_reports_require_hr_management(): void
    {
        $this->get(HrReports::getUrl())->assertRedirect('/admin/login');
        $this->actingAs($this->userWithRole('school_head'));
        $this->get(HrReports::getUrl())->assertForbidden();
        $this->get(route('documents.hr-report', HrReport::GovernmentIds))->assertForbidden();

        $this->actingAs($this->userWithRole('hr_officer'));
        $response = $this->get(HrReports::getUrl())->assertOk()->assertSee('Print report');
        $document = new DOMDocument;
        $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $sidebar = new DOMXPath($document);
        $menu = $sidebar->query('//li[@data-group-label="HR"]/ul/li[@data-sidebar-section="hr-reports"]/details[@open]')->item(0);

        $this->assertNotNull($menu);
        $this->assertSame('Reports and Statistics', $sidebar->query('./summary', $menu)->item(0)->getAttribute('aria-label'));
        $items = collect(iterator_to_array($sidebar->query('./ul/li/*', $menu)))->map(fn ($item) => trim($item->textContent))->all();
        $this->assertSame([
            'Separating Employee Listing', 'Separated Employees', 'Children', 'Education', 'Trainings',
            'Research', 'Offenses', 'Leave Summary', 'Leave Applications', 'Skills / Language', 'SSS / TIN / PAG-IBIG / PERAA',
            'Official Business', 'Supervisory Listing', 'Employee Relations', 'Group Affiliations', 'Demographic Reports', 'Manpower Stats',
        ], $items);
        $this->assertCount(17, $sidebar->query('./ul/li/a', $menu));
        $this->assertCount(0, $sidebar->query('./ul/li/*[@aria-disabled="true"]', $menu));
        $this->get(HrReports::getUrl(['report' => 'unknown-report']))->assertNotFound();
    }

    public function test_separation_reports_distinguish_todays_last_day_from_past_separations(): void
    {
        $this->travelTo(Carbon::parse('2026-12-03 10:00'));
        $this->actingAs($this->userWithRole('hr_officer'));
        $this->hire(['last_name' => 'Leaving today'])->update(['employment_status' => EmploymentStatus::Resigned, 'date_separated' => '2026-12-03']);
        $this->hire(['last_name' => 'Left yesterday'])->update(['employment_status' => EmploymentStatus::Retired, 'date_separated' => '2026-12-02']);
        $this->hire(['last_name' => 'Rehired'])->update(['date_separated' => '2026-11-15']);

        $this->get(HrReports::getUrl(['report' => HrReport::Separating->value]))->assertOk()
            ->assertSee('Leaving today')->assertDontSee('Left yesterday')->assertDontSee('Rehired');
        $this->get(route('documents.hr-report', HrReport::Separated))->assertOk()
            ->assertSee('Left yesterday')->assertDontSee('Leaving today')->assertDontSee('Rehired');
    }

    public function test_education_and_government_id_reports_use_employee_records(): void
    {
        $this->actingAs($this->userWithRole('hr_officer'));
        $employee = $this->hire(['last_name' => 'Manalo', 'peraa_no' => 'PERAA-0123', 'sss_no' => '00-0123456-0']);
        $archived = $this->hire(['last_name' => 'Uy']);
        $archived->educationRecords()->create(['school_name' => 'Sample Graduate School', 'education_level' => 'Masters', 'year_graduated' => 2018]);
        $archived->delete();

        $this->get(HrReports::getUrl(['report' => HrReport::Education->value]))->assertOk()
            ->assertSee('Sample Graduate School')->assertSee('Uy, Ana')->assertSee('2018');
        $this->get(route('documents.hr-report', ['report' => HrReport::GovernmentIds, 'employee_id' => $employee->id]))
            ->assertOk()->assertSee('PERAA-0123')->assertSee('00-0123456-0')->assertDontSee('Uy, Ana')
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_leave_reports_use_the_june_leave_year_and_application_status(): void
    {
        $this->actingAs($this->userWithRole('hr_officer'));
        $employee = $this->hire(['sex' => Sex::Female]);
        $type = $this->leaveType('VL');
        $employee->leaveCredits()->create(['leave_type_id' => $type->id, 'year' => 2026, 'credits' => 12]);
        $employee->leaveRequests()->create([
            'leave_type_id' => $type->id, 'starts_on' => '2026-05-29', 'ends_on' => '2026-06-02',
            'days' => 3, 'status' => LeaveStatus::Approved,
        ]);
        $employee->leaveRequests()->create([
            'leave_type_id' => $type->id, 'starts_on' => '2026-06-08', 'ends_on' => '2026-06-08',
            'days' => 0.5, 'half_day' => true, 'status' => LeaveStatus::Pending,
        ]);
        $filters = ['year' => 2026, 'employee_id' => $employee->id, 'leave_type_id' => $type->id];

        $rows = collect(app(HrReportService::class)->rows(HrReport::LeaveSummary, $filters));
        $this->assertSame(
            ['credits' => '12', 'used' => '2', 'pending' => '0.5', 'available' => '9.5'],
            array_intersect_key($rows->sole(), array_flip(['credits', 'used', 'pending', 'available'])),
        );
        $this->get(route('documents.hr-report', ['report' => HrReport::LeaveSummary, ...$filters]))
            ->assertOk()->assertSee('2026–2027')->assertSee('Vacation Leave')->assertSee('9.5');
        $this->get(route('documents.hr-report', [
            'report' => HrReport::LeaveApplications, 'status' => LeaveStatus::Pending->value, 'through' => '2026-06-30',
        ]))->assertOk()->assertSee('Jun 8, 2026')->assertDontSee('May 29, 2026');
    }

    public function test_official_business_filters_apply_to_the_screen_and_printout(): void
    {
        $this->actingAs($this->userWithRole('hr_officer'));
        $office = Department::query()->create(['code' => 'OV-A', 'name' => 'Office A']);
        $otherOffice = Department::query()->create(['code' => 'OV-B', 'name' => 'Office B']);
        $employee = $this->hire(['department_id' => $office->id]);
        $other = $this->hire(['department_id' => $otherOffice->id]);
        $details = ['destination' => 'Partner campus', 'starts_on' => '2026-12-01', 'ends_on' => '2026-12-04'];
        $employee->officialBusinessEntries()->create(['purpose' => 'Workshop overlapping date range', ...$details]);
        $other->officialBusinessEntries()->create(['purpose' => 'Other office workshop', ...$details]);
        $filters = ['department_id' => $office->id, 'from' => '2026-12-03', 'through' => '2026-12-03'];

        Livewire::withQueryParams(['report' => HrReport::OfficialBusiness->value])->test(HrReports::class)
            ->assertSee('Other office workshop')->fillForm($filters, 'filtersForm')->call('applyReportFilters')
            ->assertHasNoErrors()->assertSee('Workshop overlapping date range')->assertDontSee('Other office workshop')
            ->assertSee(route('documents.hr-report', ['report' => HrReport::OfficialBusiness, ...$filters]));
        $this->get(route('documents.hr-report', ['report' => HrReport::OfficialBusiness, ...$filters]))
            ->assertOk()->assertSee('Office A')->assertSee('Workshop overlapping date range')->assertSee('4 days')
            ->assertDontSee('Other office workshop');
    }

    public function test_demographics_and_manpower_count_only_active_employees(): void
    {
        $this->actingAs($this->userWithRole('hr_officer'));
        $office = Department::query()->create(['code' => 'REPORT-COUNT', 'name' => 'Library Services']);
        $this->hire(['department_id' => $office->id, 'sex' => Sex::Female, 'civil_status' => CivilStatus::Married]);
        $this->hire(['department_id' => $office->id, 'sex' => Sex::Male], ['employment_status' => EmploymentStatus::Probationary]);
        $this->hire(['department_id' => $office->id, 'sex' => Sex::Male])->update(['employment_status' => EmploymentStatus::Resigned]);
        $service = app(HrReportService::class);

        $headcount = collect($service->rows(HrReport::Manpower, []))->firstWhere('department', 'Library Services');
        $this->assertSame(1, $headcount['regular']);
        $this->assertSame(1, $headcount['probationary']);
        $this->assertSame(2, $headcount['total']);
        $male = collect($service->rows(HrReport::Demographics, []))->firstWhere('group', 'Male');
        $this->assertSame(1, $male['count']);
        $this->assertSame('50.0%', $male['share']);

        $this->get(HrReports::getUrl(['report' => HrReport::Demographics->value]))->assertOk()->assertSee('Civil status')->assertSee('Married');
        $this->get(route('documents.hr-report', HrReport::Manpower))->assertOk()->assertSee('Library Services')->assertSee('Total');
    }

    public function test_personnel_reports_list_the_matching_records_on_screen_and_in_print(): void
    {
        $this->actingAs($this->userWithRole('hr_officer'));
        $person = $this->hire(['personnel_details' => [
            'skills' => [['name' => 'Records management', 'years' => '4.5']],
            'languages' => [['name' => 'Cebuano', 'fluency' => 'Fluent', 'speak' => true, 'read' => true, 'write' => false]],
        ]]);
        $other = $this->hire(['last_name' => 'Other employee']);
        $fixtures = [
            [HrReport::Children, PersonnelScreen::Family, 'Sample child', ['relationship' => 'Child', 'occupation_or_school' => 'Sample school'], 'Sample school'],
            [HrReport::Trainings, PersonnelScreen::Trainings, 'Records workshop', ['organizer' => 'Sample organizer', 'hours' => '7.5', 'ended_on' => '2026-04-03'], 'Sample organizer'],
            [HrReport::Research, PersonnelScreen::Scholarships, 'Research project', ['category' => 'Research', 'sponsor' => 'Sample institute'], 'Sample institute'],
            [HrReport::Offenses, PersonnelScreen::Offenses, 'Recorded incident', ['status' => 'Resolved', 'action' => 'Written notice'], 'Written notice'],
            [HrReport::GroupAffiliations, PersonnelScreen::Affiliations, 'Example professional association', ['role' => 'Committee member'], 'Committee member'],
        ];
        foreach ($fixtures as [$report, $kind, $title, $details, $display]) {
            $record = ['kind' => $kind, 'recorded_on' => '2026-04-01', 'details' => $details];
            $person->personnelRecords()->create(['title' => $title, ...$record]);
            $person->personnelRecords()->create(['title' => 'Deleted personnel entry', ...$record])->delete();
            $other->personnelRecords()->create(['title' => 'Other employee entry', ...$record]);
        }
        $person->personnelRecords()->create(['kind' => PersonnelScreen::Family, 'title' => 'Spouse only', 'details' => ['relationship' => 'Spouse']]);
        $person->personnelRecords()->create(['kind' => PersonnelScreen::Scholarships, 'title' => 'Scholarship only', 'details' => ['category' => 'Scholarship']]);
        $person->personnelRecords()->create(['kind' => PersonnelScreen::Trainings, 'title' => 'Earlier workshop', 'recorded_on' => '2026-03-01']);

        foreach ($fixtures as [$report, , $title, , $display]) {
            $this->get(HrReports::getUrl(['report' => $report->value]))->assertOk()->assertSee([$title, $display])
                ->assertDontSee('Deleted personnel entry')->assertDontSee('Spouse only')->assertDontSee('Scholarship only');
            $this->get(route('documents.hr-report', [
                'report' => $report, 'employee_id' => $person->id, 'from' => '2026-04-01', 'through' => '2026-04-01',
            ]))->assertOk()->assertSee([$title, $display])->assertDontSee('Other employee entry')->assertDontSee('Earlier workshop');
        }

        $this->get(HrReports::getUrl(['report' => HrReport::Skills->value]))->assertOk()->assertSee(['Records management', 'Cebuano', '4.5']);
        $this->get(route('documents.hr-report', ['report' => HrReport::Skills, 'employee_id' => $person->id]))
            ->assertOk()->assertSee(['Records management', 'Cebuano', 'Speak, Read']);

        $page = app(HrReportService::class)->paginate(HrReport::Skills, ['employee_id' => $person->id], 2, 1);
        $this->assertSame(2, $page->total());
        $this->assertSame('Cebuano', $page->items()[0]['name']);
    }

    public function test_supervisory_listing_uses_the_supervisor_saved_in_personal_data(): void
    {
        $this->actingAs($this->userWithRole('hr_officer'));
        $supervisor = $this->hire(['last_name' => 'Team supervisor']);
        $employee = $this->hire(['last_name' => 'Direct report', 'team' => 'Library team']);
        $inactive = $this->hire(['last_name' => 'Separated report', 'supervisor_id' => $supervisor->id]);
        $inactive->update(['employment_status' => EmploymentStatus::Resigned]);

        Livewire::test(EditEmployee::class, ['record' => $employee->getRouteKey()])->assertSee('Direct supervisor')
            ->fillForm(['supervisor_id' => $supervisor->id])->call('save')->assertHasNoFormErrors();
        $this->assertTrue($employee->fresh()->supervisor->is($supervisor));
        $this->get(HrReports::getUrl(['report' => HrReport::Supervisory->value]))->assertOk()
            ->assertSee(['Direct report, Ana', 'Team supervisor, Ana', 'Library team', 'Unassigned'])->assertDontSee('Separated report, Ana');
        $filteredPrint = route('documents.hr-report', ['report' => HrReport::Supervisory, 'supervisor_id' => $supervisor->id]);
        Livewire::withQueryParams(['report' => HrReport::Supervisory->value])->test(HrReports::class)
            ->fillForm(['supervisor_id' => $supervisor->id], 'filtersForm')->call('applyReportFilters')
            ->assertHasNoErrors()->assertSee(['Direct report, Ana', $filteredPrint])->assertDontSee('Unassigned');
        $this->get($filteredPrint)
            ->assertOk()->assertSee(['Direct report, Ana', 'Team supervisor, Ana'])->assertDontSee('Unassigned')->assertDontSee('Separated report, Ana');

        try {
            app(EmployeeService::class)->updatePersonalData($supervisor, ['supervisor_id' => $employee->id], $supervisor->currentContract->id);
            $this->fail('An employee cannot report to someone already in their own reporting chain.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('supervisor_id', $exception->errors());
        }
        $this->assertNull($supervisor->fresh()->supervisor_id);
    }

    public function test_employee_relations_report_and_case_management_have_separate_permissions(): void
    {
        $report = HrReports::getUrl(['report' => HrReport::EmployeeRelations->value]);
        $print = route('documents.hr-report', HrReport::EmployeeRelations);
        $cases = PersonnelMaintenance::getUrl(['screen' => PersonnelScreen::Relations->value]);
        $staff = User::factory()->create()->givePermissionTo(['hr.view', 'hr.manage', 'page.hr.reports.employee-relations']);

        $this->actingAs($staff)->get($report)->assertOk()->assertDontSee('Manage employee relations cases');
        $this->get($cases)->assertForbidden();
        $this->get(route('documents.hr-report', HrReport::Offenses))->assertForbidden();

        $this->actingAs($this->userWithRole('hr_officer'))->get($report)->assertOk()->assertSee($cases);
        $employee = $this->hire();
        $page = Livewire::withQueryParams(['screen' => PersonnelScreen::Relations->value, 'employee' => $employee->id])
            ->test(PersonnelMaintenance::class);
        $details = ['category' => 'Mediation', 'status' => 'Open', 'notes' => 'Confidential notes about the case'];
        $page->callTableAction('create', data: [
            'title' => 'Sample workplace case', 'recorded_on' => '2026-04-01',
            'details' => [...$details, 'ended_on' => '2026-03-01'],
        ])->assertHasTableActionErrors(['details.ended_on' => 'after_or_equal']);
        $page->setTableActionData(['details' => [...$details, 'ended_on' => null]])->callMountedTableAction()->assertHasNoTableActionErrors();
        $this->actingAs($staff)->get($print)->assertOk()->assertSee(['Sample workplace case', 'Mediation', 'Open'])
            ->assertDontSee('Confidential notes about the case')->assertHeader('Cache-Control', 'no-store, private');
    }
}
