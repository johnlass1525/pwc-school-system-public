<?php

namespace Tests\Feature\HR;

use App\Modules\HR\Filament\Pages\BiometricPunchHistory;
use App\Modules\HR\Filament\Pages\EdtrZonePunchHistory;
use App\Modules\HR\Filament\Pages\EdtrZoning;
use App\Modules\HR\Models\BiometricPunch;
use App\Modules\HR\Models\EdtrZone;
use App\Modules\HR\Services\BiometricEnrollmentService;
use App\Modules\Students\Models\Student;
use Dom\HTMLDocument;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

class EdtrZoningTest extends HrTestCase
{
    public function test_dtr_zoning_dropdown_opens_all_four_pages(): void
    {
        $this->actingAs($this->userWithRole('hr_officer'));
        $response = $this->get(EdtrZoning::getUrl())->assertOk();
        $document = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR);
        $menu = $document->querySelector('summary[aria-label="DTR Zoning"]')->parentElement;
        $this->assertTrue($menu->hasAttribute('open'));

        $links = $menu->querySelectorAll('ul li a');
        $this->assertCount(4, $links);
        foreach (array_values(EdtrZoning::SCREENS) as $index => $label) {
            $link = $links->item($index);
            $this->assertSame($label, trim($link->textContent));
            $this->get($link->getAttribute('href'))->assertOk()->assertSee($label);
        }
    }

    public function test_zoning_pages_require_hr_management_and_page_access(): void
    {
        $this->actingAs($this->userWithRole('payroll_officer'));
        $this->get(EdtrZoning::getUrl())->assertForbidden();
        $this->get(EdtrZonePunchHistory::getUrl())->assertForbidden();
        $this->get(BiometricPunchHistory::getUrl())->assertOk()->assertDontSeeHtml('aria-label="DTR Zoning"');
    }

    public function test_kiosk_records_the_zone_and_keeps_the_zone_comparison_for_punch_history(): void
    {
        $this->travelTo('2026-12-15 08:00:00');
        Http::fake();
        $this->actingAs($this->userWithRole('hr_officer'));

        Livewire::test(EdtrZoning::class)->callTableAction('create', data: [
            'name' => 'Main Campus', 'location' => 'Main Hall', 'is_active' => true,
        ])->assertHasNoTableActionErrors();
        $main = EdtrZone::query()->sole();
        $annex = EdtrZone::query()->create(['name' => 'Annex', 'is_active' => true]);
        $inactive = EdtrZone::query()->create(['name' => 'Inactive', 'is_active' => false]);

        $kiosk = Livewire::withQueryParams(['screen' => 'kiosk-zone'])->test(EdtrZoning::class);
        $kiosk->fillForm(['edtr_zone_id' => $inactive->id])->callAction('saveKioskZone')->assertHasErrors('data.edtr_zone_id');
        $kiosk->fillForm(['edtr_zone_id' => $main->id])->callAction('saveKioskZone')->assertHasNoErrors();
        $this->assertSame($main->id, EdtrZone::localKioskZoneId());

        $employee = $this->hire();
        $assignments = Livewire::withQueryParams(['screen' => 'employee-zones'])->test(EdtrZoning::class);
        $assignments->callTableAction('assignZone', $employee, data: ['edtr_zone_id' => $annex->id])->assertHasNoTableActionErrors();
        $this->assertTrue($employee->fresh()->edtrZone->is($annex));
        $assistant = Student::factory()->create(['first_name' => 'ZonedAssistant']);

        $enrollments = app(BiometricEnrollmentService::class);
        $enrollments->assignCard($employee, '123001');
        $enrollments->setFingerprintBypass($employee, true);
        $enrollments->assignCard($assistant, '123002');
        $enrollments->setFingerprintBypass($assistant, true);

        $this->postJson(route('biometric-kiosk.punch'), ['card_code' => '123001'])->assertOk()->assertJsonPath('direction', 'Time In');
        $mismatch = BiometricPunch::query()->sole();
        $this->assertTrue($mismatch->zone->is($main));
        $this->assertFalse($mismatch->zone_assignment_matched);
        $this->assertSame('08:00:00', $employee->attendanceLogs()->sole()->time_in);

        $assignments->callTableAction('assignZone', $employee, data: ['edtr_zone_id' => $main->id])->assertHasNoTableActionErrors();
        $this->travel(1)->minute();
        $this->postJson(route('biometric-kiosk.punch'), ['card_code' => '123001'])->assertOk()->assertJsonPath('direction', 'Time Out');
        $this->assertTrue(BiometricPunch::query()->latest('id')->firstOrFail()->zone_assignment_matched);
        $this->assertFalse($mismatch->fresh()->zone_assignment_matched);

        $this->postJson(route('biometric-kiosk.punch'), ['card_code' => '123002'])->assertOk();
        $studentPunch = BiometricPunch::query()->latest('id')->firstOrFail();
        $this->assertTrue($studentPunch->zone->is($main));
        $this->assertNull($studentPunch->zone_assignment_matched);

        $main->update(['is_active' => false]);
        $this->travel(1)->minute();
        $this->postJson(route('biometric-kiosk.punch'), ['card_code' => '123002'])->assertOk();
        $this->assertNull(BiometricPunch::query()->latest('id')->firstOrFail()->edtr_zone_id);
        $this->get(EdtrZonePunchHistory::getUrl())->assertOk()
            ->assertSee(['Main Campus', 'Outside assigned zone', 'ZonedAssistant'])->assertDontSee('8:02:00 AM');
        Http::assertNothingSent();
    }
}
