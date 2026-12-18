<?php

namespace Tests\Feature\HR;

use App\Modules\HR\Enums\SecurityMaintenanceType;
use App\Modules\HR\Filament\Pages\SecurityMaintenanceDtr;
use App\Modules\HR\Models\SecurityMaintenancePerson;
use App\Modules\HR\Services\SecurityMaintenanceImportService;
use Dom\HTMLDocument;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

class SecurityMaintenanceDtrCardsTest extends HrTestCase
{
    public function test_guard_and_maintenance_generators_have_separate_pages_and_scoped_cards(): void
    {
        $guard = $this->person(SecurityMaintenanceType::Guard, 1);
        $maintenance = $this->person(SecurityMaintenanceType::Maintenance, 2);
        $this->actingAs($this->userWithRole('hr_officer'));
        $guardUrl = SecurityMaintenanceDtr::getUrl(['report' => 'guard-dtr']);
        $maintenanceUrl = SecurityMaintenanceDtr::getUrl(['report' => 'maintenance-dtr']);
        $this->get($guardUrl)->assertOk()
            ->assertSee(['Guard DTR Generator', 'Maintenance DTR Generator', $guardUrl, $maintenanceUrl])
            ->assertSeeHtml('[data-group-label="Security & Maintenance Management"]) .fi-sidebar-item-btn > .fi-sidebar-item-grouped-border');
        $this->get($maintenanceUrl)->assertOk()->assertSee('Maintenance DTR Generator');
        $cutoff = ['month' => '2026-12', 'cutoff' => 1];
        foreach (['guard-dtr' => 'guard', 'maintenance-dtr' => 'maintenance'] as $report => $designation) {
            $generator = Livewire::withQueryParams(['report' => $report])->test(SecurityMaintenanceDtr::class)
                ->assertSet('designation', $designation)->assertFormFieldIsHidden('designation', 'content')
                ->assertFormFieldIsHidden('orientation', 'content')->assertDontSee('Cards per page')
                ->set('month', '2026-12')->set('cutoff', 1)->set('approvedBy', 'Duty Approver')
                ->assertDontSeeHtml('<iframe')
                ->callAction(TestAction::make('generate')->schemaComponent('dtrReportActions', schema: 'content'))
                ->assertHasNoActionErrors()->assertNoRedirect();
            $previewUrl = route('documents.security-maintenance-dtr', ['designation' => $designation, ...$cutoff, 'approved_by' => 'Duty Approver', 'report' => $report], absolute: false);
            $document = HTMLDocument::createFromString($generator->html(), LIBXML_NOERROR);
            $frame = $document->querySelector('iframe[title="DTR print preview"]');

            $this->assertNotNull($frame);
            $this->assertSame($previewUrl, $frame->getAttribute('src'));
            $preview = $this->get($previewUrl)->assertOk()->assertSee(['Print 2 Cards / Page', 'Print 4 Cards / Page']);
            $printDocument = HTMLDocument::createFromString($preview->getContent(), LIBXML_NOERROR);
            $approvalInput = $printDocument->querySelector('form.print-controls input[name="approved_by"]');

            $this->assertNotNull($approvalInput);
            $this->assertSame('hidden', $approvalInput->getAttribute('type'));
            $this->assertSame('Duty Approver', $approvalInput->getAttribute('value'));
            $this->assertStringContainsString('Duty Approver', $printDocument->querySelector('.dtr-card footer')->textContent);
        }

        $this->get(route('documents.security-maintenance-dtr', ['report' => 'maintenance-dtr', ...$cutoff]))
            ->assertOk()->assertSee(['Maintenance DTR', $maintenance->full_name, 'Duration', '0d 8h 15m', '8.25 hrs', 'Checked/Verified By', 'Date Signed'])
            ->assertDontSee($guard->full_name);
        $this->get(route('documents.security-maintenance-dtr', [
            'report' => 'maintenance-dtr', 'designation' => 'guard', 'personnel_id' => $guard->id, ...$cutoff,
        ]))->assertNotFound();
    }

    public function test_duty_cards_group_in_legal_portrait_in_both_layouts_and_keep_approval(): void
    {
        foreach (range(1, 5) as $index) {
            $this->person(SecurityMaintenanceType::Guard, $index);
        }
        $this->actingAs($this->userWithRole('hr_officer'));

        foreach ([4 => [4, 1], 2 => [2, 2, 1]] as $cardsPerPage => $sizes) {
            $response = $this->get(route('documents.security-maintenance-dtr', [
                'report' => 'guard-dtr', 'month' => '2026-12', 'cutoff' => 1,
                'approved_by' => 'Duty Approver', 'cards_per_page' => $cardsPerPage, 'auto_print' => 1,
            ]))->assertOk()->assertSee(['Guard DTR', 'legal portrait', 'Duty Approver', 'Print 4 Cards / Page', 'Print 2 Cards / Page'])
                ->assertSeeHtml("window.addEventListener('load', () => window.print()");
            $document = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR);
            $pages = iterator_to_array($document->querySelectorAll('.dtr-page'));
            $this->assertSame($sizes, array_map(fn ($page): int => $page->querySelectorAll('.dtr-card')->length, $pages));
        }
    }

    public function test_each_print_layout_keeps_a_persons_attendance_on_one_dtr_card(): void
    {
        $guard = $this->person(SecurityMaintenanceType::Guard, 1);
        $this->actingAs($this->userWithRole('hr_officer'));
        $additionalPunches = [];
        foreach (range(0, 29) as $shift) {
            $date = sprintf('2026-12-%02d', intdiv($shift, 3) + 1);
            $startHour = ($shift % 3) * 2;
            $additionalPunches[] = ['legacy_id' => 1000 + $shift * 2, 'security_maintenance_id' => $guard->id, 'punched_at' => sprintf('%s %02d:00:00', $date, $startHour), 'direction' => 'in'];
            $additionalPunches[] = ['legacy_id' => 1001 + $shift * 2, 'security_maintenance_id' => $guard->id, 'punched_at' => sprintf('%s %02d:00:00', $date, $startHour + 1), 'direction' => 'out'];
        }
        DB::table(SecurityMaintenanceImportService::PUNCH_TABLE)->insert($additionalPunches);

        foreach ([2, 4] as $cardsPerPage) {
            $response = $this->get(route('documents.security-maintenance-dtr', [
                'report' => 'guard-dtr', 'personnel_id' => $guard->id, 'month' => '2026-12', 'cutoff' => 1,
                'cards_per_page' => $cardsPerPage, 'auto_print' => 1,
            ]))->assertOk();
            $document = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR);

            $this->assertSame(1, $document->querySelectorAll('.dtr-card')->length);
            $this->assertSame(31, $document->querySelectorAll('.dtr-card tbody tr')->length);
            $this->assertSame('Total Hours 38.25 hrs', $document->querySelector('.dtr-card .total')->textContent);
        }
    }

    private function person(SecurityMaintenanceType $designation, int $index): SecurityMaintenancePerson
    {
        $person = SecurityMaintenancePerson::query()->create([
            'personnel_no' => 'DTR-'.$index,
            'first_name' => 'Fixture',
            'last_name' => 'Person '.$index,
            'designation' => $designation,
            'sex' => 'female',
            'date_hired' => '2024-01-01',
        ]);
        DB::table(SecurityMaintenanceImportService::PUNCH_TABLE)->insert([
            ['legacy_id' => $index * 10, 'security_maintenance_id' => $person->id, 'punched_at' => '2026-12-10 08:00:00', 'direction' => 'in'],
            ['legacy_id' => $index * 10 + 1, 'security_maintenance_id' => $person->id, 'punched_at' => '2026-12-10 16:15:00', 'direction' => 'out'],
        ]);

        return $person;
    }
}
