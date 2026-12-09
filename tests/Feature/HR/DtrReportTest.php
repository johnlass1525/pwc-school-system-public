<?php

namespace Tests\Feature\HR;

use App\Modules\Accounts\Models\SystemBranding;
use App\Modules\HR\Filament\Pages\Edtr;
use App\Modules\HR\Models\BiometricEnrollment;
use App\Modules\HR\Models\Department;
use App\Modules\HR\Models\EdtrHoliday;
use App\Modules\HR\Models\EdtrSetting;
use App\Modules\HR\Services\AttendanceService;
use App\Modules\HR\Services\EdtrService;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

class DtrReportTest extends HrTestCase
{
    public function test_cutoff_summary_filters_employees_and_can_show_a_custom_period(): void
    {
        $this->actingAs($this->userWithRole('hr_officer'));
        $office = Department::query()->create(['code' => 'DTR-ADM', 'name' => 'DTR Administration']);
        $employee = $this->hire(['department_id' => $office->id, 'employment_type' => 'full_time', 'first_name' => 'CutoffResult']);
        $this->hire(['first_name' => 'OtherOffice']);
        $this->hire(['department_id' => $office->id, 'employment_type' => 'full_time', 'first_name' => 'WithoutEntry']);
        EdtrSetting::query()->create(['section' => 'cut-off', 'values' => ['from' => '2026-11-26', 'through' => '2026-12-10']]);
        app(AttendanceService::class)->record($employee, '2026-11-26', '09:00', '17:00', remarks: 'Inline attendance detail');

        $page = Livewire::withQueryParams(['screen' => 'print-dtr'])->test(Edtr::class)
            ->set('data.employment_type', 'full_time')
            ->set('data.office_prefix', 'DTR Admin')
            ->set('data.with_dtr', true)
            ->set('data.hour_format', true)
            ->call('generateDtr')->assertHasNoErrors()->assertNoRedirect()
            ->assertSee(['DTR Summary', 'Nov 26, 2026 – Dec 10, 2026', 'CutoffResult', '08:00', 'Required hours', 'Hours worked'])
            ->assertDontSee('OtherOffice')->assertDontSee('WithoutEntry')->assertDontSee('Inline attendance detail');

        $markup = $this->markup($page->html());
        $this->assertCount(1, $markup->query('//form[@id="edtr-dtr-filters" and @*[name()="wire:submit" and .="generateDtr"]]'));
        $this->assertCount(1, $markup->query('//button[@type="submit" and @form="edtr-dtr-filters"]'));
        $this->assertCount(1, $markup->query('//button[@*[name()="wire:click" and .="toggleDtrEmployee('.$employee->id.')"]]'));
        $closedPrintUrl = $this->printUrl($page->html());
        $this->get($closedPrintUrl)->assertOk()->assertDontSee('Inline attendance detail');

        $page->call('toggleDtrEmployee', $employee->id)->assertNoRedirect()->assertSee(['DTR Summary', 'Inline attendance detail']);
        $summaryPrint = $this->get($this->printUrl($page->html()))->assertOk()
            ->assertSeeInOrder(['DTR Summary', 'Required hours', 'Hours worked', 'Daily time entries', '9:00 AM', '5:00 PM', 'Inline attendance detail'])
            ->assertDontSee('OtherOffice');
        $this->assertCount(1, $this->markup($summaryPrint->getContent())->query('//img[@class="dtr-logo" and contains(@src, "/images/school-logo.png")]'));

        $page->call('toggleDtrEmployee', $employee->id)->assertNoRedirect()->assertDontSee('Inline attendance detail');
        $this->assertSame($closedPrintUrl, $this->printUrl($page->html()));
        $page->set('data.employee_id', $employee->id)->call('generateDtr')->assertHasNoErrors()->assertNoRedirect()
            ->assertSee(['DTR Summary', 'Inline attendance detail']);

        $page->set('data.date_mode', 'custom')->set('data.from', '2026-11-27')->set('data.through', '2026-11-27')
            ->call('generateDtr')->assertHasNoErrors()->assertSee('No employees match the report filters.');
    }

    public function test_other_format_prints_the_whole_month_with_punch_intervals_and_recorded_awol(): void
    {
        $this->actingAs($this->userWithRole('hr_officer'));
        $logoPath = 'system-branding/dtr-school-logo.png';
        Storage::fake('public')->put($logoPath, 'Test logo');
        SystemBranding::query()->create(['id' => 1, 'system_name' => 'DTR Test School', 'logo_path' => $logoPath]);
        $employee = $this->hire();
        $attendance = app(AttendanceService::class);
        $attendance->record($employee, '2026-11-02', '08:00', '16:00', 'biometric', 'From kiosk');
        $attendance->record($employee, '2026-12-01', '08:00', '17:00', remarks: 'December entry');
        $employee->attendanceLogs()->create(['work_date' => '2026-11-03', 'source' => 'manual', 'exception_status' => 'awol']);
        EdtrHoliday::query()->create(['holiday_date' => '2026-11-30', 'name' => 'Bonifacio Day']);
        EdtrSetting::query()->create(['section' => 'rest-days', 'values' => ['days' => [6, 7]]]);
        $identity = BiometricEnrollment::query()->create(['employee_id' => $employee->id]);
        foreach (['08:00:00' => 'in', '12:00:00' => 'out', '13:00:00' => 'in', '16:00:00' => 'out'] as $time => $direction) {
            $identity->punches()->create(['work_date' => '2026-11-02', 'punched_at' => "2026-11-02 {$time}", 'direction' => $direction]);
        }

        $page = Livewire::withQueryParams(['screen' => 'print-dtr'])->test(Edtr::class)
            ->set('data.monthly', true)->set('data.month', '2026-11')->set('data.employee_id', $employee->id)
            ->set('data.show_exception_summary', true)->set('data.show_weekday', true)
            ->call('generateDtr')->assertHasNoErrors()
            ->assertSet('dtrFilters.from', '2026-11-01')->assertSet('dtrFilters.through', '2026-11-30')
            ->assertSee(['Monthly Daily Time Record', 'Nov 1, 2026 – Nov 30, 2026', 'Sun, Nov 1', 'Mon, Nov 30',
                'Bonifacio Day', 'Rest day', 'AWOL hours', '1:00 PM', '7.00', 'Print DTR', 'Prepared by'])
            ->assertDontSee('December entry');

        preg_match_all('/<time datetime="2026-11-\d{2}">/', $page->html(), $days);
        $this->assertCount(30, $days[0]);
        $page->set('data.month', '2028-02')->call('generateDtr')->assertHasNoErrors()
            ->assertSet('dtrFilters.through', '2028-02-29')->assertSee('Tue, Feb 29');

        $secondEmployee = $this->hire(['first_name' => 'Maria']);
        $page->set('data.month', '2026-11')->set('data.employee_id', null)->set('data.employees_per_sheet', '2')
            ->call('generateDtr')->assertHasNoErrors()->assertSee([$employee->employee_no, $secondEmployee->employee_no])
            ->assertSee('class="dtr-sheet dtr-sheet-paired"', escape: false)->assertSee('A3 landscape', escape: false);

        $printUrl = $this->printUrl($page->html());
        $print = $this->get($printUrl)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('class="dtr-print-document"', escape: false)
            ->assertSee([$employee->employee_no, $secondEmployee->employee_no, 'Mon, Nov 30', 'Bonifacio Day'])
            ->assertSee("window.addEventListener('load', () => window.print()", escape: false)
            ->assertDontSee('edtr-dtr-filters')->assertDontSee('December entry');
        $printMarkup = $this->markup($print->getContent());
        $this->assertCount(60, $printMarkup->query('//time[starts-with(@datetime, "2026-11-")]'));
        $this->assertCount(2, $printMarkup->query('//tr[contains(@class, "dtr-holiday-row") and .//time[@datetime="2026-11-30"] and contains(., "Bonifacio Day")]'));
        $this->assertCount(2, $printMarkup->query('//article//img[@class="dtr-logo" and contains(@src, "/storage/'.$logoPath.'")]'));
        $this->get($printUrl.'&dtrPage=99')->assertForbidden();

        $page->set('data.monthly', false)->call('generateDtr')->assertHasNoErrors()->assertNoRedirect()->assertSee('DTR Summary');
        $this->actingAs($this->userWithRole('cashier'))->get($printUrl)->assertForbidden();
    }

    public function test_holidays_appear_in_the_summary_and_exception_only_employee_printout(): void
    {
        $this->actingAs($this->userWithRole('hr_officer'));
        $employee = $this->hire();
        EdtrSetting::query()->create(['section' => 'cut-off', 'values' => ['from' => '2026-12-23', 'through' => '2026-12-26']]);
        EdtrSetting::query()->create(['section' => 'dtr-settings', 'values' => ['show_remarks' => false, 'grace_minutes' => 0]]);
        $employee->attendanceLogs()->create(['work_date' => '2026-12-23', 'minutes_late' => 10, 'source' => 'manual', 'remarks' => 'Private attendance remark']);
        app(EdtrService::class)->addHolidayRange(Carbon::parse('2026-12-24'), Carbon::parse('2026-12-25'), [
            'name' => 'Christmas Break', 'group_id' => null, 'restrict_dtr' => false,
        ]);
        EdtrHoliday::query()->create(['holiday_date' => '2026-12-26', 'name' => 'Removed closure'])->delete();
        EdtrHoliday::query()->create(['holiday_date' => '2026-12-27', 'name' => 'Out of range closure']);

        $page = Livewire::withQueryParams(['screen' => 'print-dtr'])->test(Edtr::class)
            ->set('data.exceptions_only', true)->call('generateDtr')->assertHasNoErrors()
            ->assertSeeInOrder(['Holidays in this period', 'Dec 24, 2026', 'Christmas Break', 'Dec 25, 2026', 'Christmas Break'])
            ->assertDontSee('Removed closure')->assertDontSee('Out of range closure');

        $summary = $this->get($this->printUrl($page->html()))->assertOk()->assertSee(['Holidays in this period', 'Christmas Break']);
        $this->assertCount(2, $this->markup($summary->getContent())->query('//section[@aria-label="Holidays in this period"]//time'));
        $page->call('toggleDtrEmployee', $employee->id)->assertSee('Holiday · Christmas Break')->assertDontSee('Private attendance remark');

        $detail = $this->get(route('documents.dtr', [
            'employee' => $employee, 'from' => '2026-12-23', 'through' => '2026-12-26', 'exceptions_only' => 1,
        ]))->assertOk()->assertSee('Holiday · Christmas Break')->assertDontSee('Private attendance remark')
            ->assertDontSee('Removed closure')->assertDontSee('Out of range closure');
        $this->assertCount(2, $this->markup($detail->getContent())->query('//tr[contains(@class, "dtr-holiday-row")]'));
    }

    private function printUrl(string $html): string
    {
        $links = $this->markup($html)->query('//a[@target="_blank" and contains(@href, "/admin/documents/dtr-print")]');
        $this->assertCount(1, $links);
        $link = $links->item(0);
        $this->assertStringContainsString('popup,width=960,height=700', $link->getAttribute('onclick'));

        return $link->getAttribute('href');
    }

    private function markup(string $html): DOMXPath
    {
        $document = new DOMDocument;
        $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);

        return new DOMXPath($document);
    }
}
