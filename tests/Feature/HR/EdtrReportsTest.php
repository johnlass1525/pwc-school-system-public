<?php

namespace Tests\Feature\HR;

use App\Modules\HR\Enums\EdtrReport;
use App\Modules\HR\Enums\LeaveStatus;
use App\Modules\HR\Filament\Pages\Edtr;
use App\Modules\HR\Filament\Pages\EdtrReports;
use App\Modules\HR\Models\BiometricEnrollment;
use App\Modules\HR\Models\EdtrHoliday;
use App\Modules\HR\Models\EdtrWorkSchedule;
use App\Modules\HR\Models\LeaveRequest;
use App\Modules\HR\Services\EdtrReportService;
use App\Modules\Payroll\Models\Overtime;
use App\Modules\Payroll\Models\PayrollRun;
use Dom\HTMLDocument;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

class EdtrReportsTest extends HrTestCase
{
    public function test_statistics_menu_lists_every_report_in_order_and_print_endpoints_require_access(): void
    {
        $this->actingAs($this->userWithRole('super_admin'));
        $response = $this->get(EdtrReports::getUrl(['report' => EdtrReport::Holidays->value]))->assertOk();
        $document = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR);
        $menu = $document->querySelector('summary[aria-label="Statistics & Reports"]')->parentElement;
        $this->assertTrue($menu->hasAttribute('open'));
        $links = $menu->querySelectorAll('ul li a');
        $this->assertCount(25, $links);

        foreach (EdtrReport::cases() as $index => $report) {
            $link = $links->item($index);
            $this->assertSame($report->label(), trim($link->textContent));
            $this->get($link->getAttribute('href'))->assertOk()->assertSee($report->label());
            if (! $report->dtrFormat()) {
                $this->get(route('documents.edtr-report', ['report' => $report->value]))->assertOk();
            }
        }

        $this->actingAs($this->userWithRole('hr_officer'));
        $deductions = ['report' => EdtrReport::Deductions->value];
        $this->get(EdtrReports::getUrl($deductions))->assertForbidden();
        $this->get(route('documents.edtr-report', $deductions))->assertForbidden();

        $this->actingAs($this->userWithRole('cashier'));
        $this->get(EdtrReports::getUrl(['report' => EdtrReport::Holidays->value]))->assertForbidden();
        $this->get(route('documents.edtr-report', ['report' => EdtrReport::Holidays->value]))->assertForbidden();
    }

    public function test_records_and_print_use_date_and_employee_filters_and_keep_recomputation_read_only(): void
    {
        $this->travelTo(Carbon::parse('2026-12-10 10:00:00'));
        $this->actingAs($this->userWithRole('hr_officer'));
        $employee = $this->hire(['first_name' => 'ReportEmployee']);
        $other = $this->hire(['first_name' => 'FilteredEmployee']);
        $date = '2026-12-01';
        foreach ([$employee, $other] as $person) {
            $person->attendanceLogs()->create(['work_date' => $date, 'source' => 'biometric', 'time_in' => '09:00:00', 'time_out' => '18:00:00', 'minutes_late' => 25]);
        }
        $leaveType = $this->leaveType('VL');
        LeaveRequest::query()->create([
            'employee_id' => $employee->id, 'leave_type_id' => $leaveType->id, 'starts_on' => $date, 'ends_on' => $date,
            'half_day' => false, 'days' => 1, 'status' => LeaveStatus::Approved, 'reason' => 'Approved leave',
            'filed_by' => auth()->id(),
        ]);
        $filters = ['from' => $date, 'through' => $date, 'employee_id' => $employee->id];
        $service = app(EdtrReportService::class);
        $preview = $service->rows(EdtrReport::RecomputeWithLeave, $filters)->sole();
        $this->assertSame(25, $preview['old_late']);
        $this->assertSame(0, $preview['late']);
        $this->assertGreaterThan(0, $service->rows(EdtrReport::Recompute, $filters)->sole()['late']);
        $this->assertSame(25, (int) $employee->attendanceLogs()->sole()->minutes_late);

        $report = ['report' => EdtrReport::Late->value];
        Livewire::withQueryParams($report)->test(EdtrReports::class)->fillForm($filters, 'filtersForm')
            ->call('applyReportFilters')->assertHasNoErrors()->assertSee('ReportEmployee')->assertDontSee('FilteredEmployee');
        $this->get(route('documents.edtr-report', $report + $filters))->assertOk()
            ->assertSeeInOrder(['Days late', 'Late (min)', 'ReportEmployee', '25'])->assertDontSee('FilteredEmployee');
        $this->get(route('documents.edtr-report', ['report' => EdtrReport::Absences->value] + $filters))
            ->assertOk()->assertSee('No matching records.');
    }

    public function test_monthly_reports_use_the_whole_month_and_the_individual_report_needs_an_employee(): void
    {
        $this->actingAs($this->userWithRole('hr_officer'));
        $employee = $this->hire();
        $other = $this->hire();
        $individual = ['screen' => 'print-dtr', 'report' => EdtrReport::IndividualMonthly->value];
        $page = Livewire::withQueryParams($individual)->test(Edtr::class)->set('data.month', '2026-11')
            ->call('generateDtr')->assertHasErrors(['data.employee_id' => 'required']);

        $page->set('data.employee_id', $employee->id)->call('generateDtr')->assertHasNoErrors()
            ->assertSet('dtrFilters.from', '2026-11-01')->assertSet('dtrFilters.through', '2026-11-30')
            ->assertSee($employee->employee_no)->assertDontSee($other->employee_no);

        Livewire::withQueryParams(['screen' => 'print-dtr', 'report' => EdtrReport::Monthly->value])->test(Edtr::class)
            ->set('data.month', '2026-11')->call('generateDtr')->assertHasNoErrors()
            ->assertSee([$employee->employee_no, $other->employee_no, 'Monthly Daily Time Record']);
    }

    public function test_holidays_overtime_kiosk_punches_and_schedule_changes_have_printable_records(): void
    {
        $this->travelTo(Carbon::parse('2026-12-10 10:00:00'));
        $this->actingAs($this->userWithRole('hr_officer'));
        config(['audit.console' => true]);
        $employee = $this->hire();
        $date = '2026-12-10';
        EdtrHoliday::query()->create(['holiday_date' => $date, 'name' => 'School closure']);
        Overtime::query()->create(['employee_id' => $employee->id, 'work_date' => $date, 'hours' => 2, 'reason' => 'Inventory']);
        EdtrWorkSchedule::query()->create(['employee_id' => $employee->id, 'starts_on' => $date,
            'schedule_type' => 'fixed', 'time_in' => '08:00:00', 'time_out' => '18:00:00',
        ])->update(['ends_on' => $date]);
        BiometricEnrollment::query()->create(['employee_id' => $employee->id])->punches()->create([
            'work_date' => $date, 'punched_at' => "$date 08:00:00", 'direction' => 'in',
        ]);
        $filters = ['from' => $date, 'through' => $date];
        foreach ([
            EdtrReport::Holidays->value => 'School closure',
            EdtrReport::Overtime->value => 'Inventory',
            EdtrReport::UncreditedOvertime->value => 'Inventory',
            EdtrReport::LoginTracking->value => '8:00:00 AM',
            EdtrReport::ChangedSchedules->value => 'Ends on',
        ] as $report => $contents) {
            $this->get(route('documents.edtr-report', ['report' => $report] + $filters))->assertOk()->assertSee($contents);
        }

        $run = PayrollRun::query()->create([
            'period_year' => 2026, 'period_month' => 12, 'cutoff' => 1, 'status' => 'posted',
            'period_from' => '2026-12-01', 'period_to' => '2026-12-15', 'pay_date' => '2026-12-15',
        ]);
        $run->lines()->create([
            'employee_id' => $employee->id, 'pay_basis' => 'monthly', 'rate' => 25000, 'absence_deduction' => 80,
            'details' => ['overtime' => ['hours' => 2, 'unpaid' => null], 'earnings' => [['name' => 'Overtime (2 h x 125%)', 'amount' => 200]]],
        ]);
        $this->get(route('documents.edtr-report', ['report' => EdtrReport::UncreditedOvertime->value] + $filters))
            ->assertOk()->assertSee('No matching records.');
        $this->actingAs($this->userWithRole('super_admin'));
        $this->get(route('documents.edtr-report', ['report' => EdtrReport::Deductions->value] + $filters))
            ->assertOk()->assertSeeInOrder([$employee->employee_no, '2026-12-01 – 2026-12-15', '80.00']);
    }
}
