<?php

namespace Tests\Feature\HR;

use App\Modules\HR\Enums\CivilStatus;
use App\Modules\HR\Enums\EmploymentStatus;
use App\Modules\HR\Enums\HrReport;
use App\Modules\HR\Enums\LeaveStatus;
use App\Modules\HR\Filament\Pages\HrReports;
use App\Modules\HR\Models\Department;
use App\Modules\HR\Services\HrReportService;
use App\Modules\Students\Enums\Sex;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Carbon;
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
        $this->assertCount(9, $sidebar->query('./ul/li/a', $menu));
        $this->assertCount(8, $sidebar->query('./ul/li/*[@aria-disabled="true"]', $menu));
        $this->get(HrReports::getUrl(['report' => HrReport::Children->value]))->assertNotFound();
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
}
