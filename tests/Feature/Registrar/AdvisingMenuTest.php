<?php

namespace Tests\Feature\Registrar;

use App\Models\User;
use App\Modules\Accounting\Filament\Pages\Assessment;
use App\Modules\Accounts\Services\AccountService;
use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Filament\Pages\Advising\SearchSubject;
use App\Modules\Registrar\Filament\Resources\Enrollments\EnrollmentResource;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Services\ClassScheduleService;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Students\Models\Student;
use DOMDocument;
use DOMXPath;
use Livewire\Livewire;

/** Enrollment > Advising & Scheduling: Advise a student, Search Subject, Assessment. */
class AdvisingMenuTest extends RegistrarTestCase
{
    /** @return array{0: DOMXPath, 1: \DOMElement|null} */
    private function menu(string $html): array
    {
        $document = new DOMDocument;
        $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);

        return [$xpath, $xpath->query('//li[@data-sidebar-section="advising-scheduling"]/details')->item(0)];
    }

    public function test_dropdown_holds_advising_pages_above_change_of_subjects(): void
    {
        $this->actingAs($this->userWithRole('super_admin'));
        [$xpath, $menu] = $this->menu($this->get(EnrollmentResource::getUrl('index'))->assertOk()->getContent());

        $this->assertTrue($menu->hasAttribute('open'));
        $labels = collect(iterator_to_array($xpath->query('./ul/li//*[contains(@class, "fi-sidebar-item-label")]', $menu)))->map(fn ($l) => trim($l->textContent))->all();
        $this->assertSame(['Advise a student', 'Search Subject', 'Assessment'], $labels);
        $this->assertSame(Assessment::getUrl(), $xpath->query('./ul/li[3]//a', $menu)->item(0)->getAttribute('href'));

        $sections = collect(iterator_to_array($xpath->query('//li[@data-group-label="Enrollment"]//li[@data-sidebar-section]')))->map->getAttribute('data-sidebar-section')->all();
        $this->assertSame(['rooms-monitoring', 'class-programs', 'faculty', 'advising-scheduling', 'change-of-subjects', 'statistics', 'reports'], $sections);
    }

    public function test_assessment_entry_shows_only_to_those_who_may_assess(): void
    {
        $this->actingAs($this->teacherWithPages('registrar.search_subject'));
        [$xpath, $menu] = $this->menu($this->get(SearchSubject::getUrl())->assertOk()->getContent());
        $labels = collect(iterator_to_array($xpath->query('./ul/li//*[contains(@class, "fi-sidebar-item-label")]', $menu)))->map(fn ($l) => trim($l->textContent))->all();
        $this->assertNotContains('Assessment', $labels);
    }

    public function test_advising_assessment_has_its_own_page_in_user_accounts(): void
    {
        $this->assertSame(['Assessment', 'Enrollment - Advising & Scheduling', Assessment::class, ['fees.view', 'fees.assess']],
            PageAccess::pages()[Assessment::ADVISING_PAGE]);
        $this->assertContains(Assessment::ADVISING_PAGE, PageAccess::keysFor(Assessment::class));

        // Ticked alone: the link under Advising & Scheduling and the page open; Fees & Assessment > Assessment is not listed.
        $user = $this->teacherWithPages('registrar.search_subject', Assessment::ADVISING_PAGE)->givePermissionTo(['fees.view', 'fees.assess']);
        $this->actingAs($user);
        $html = $this->get(SearchSubject::getUrl())->assertOk()->getContent();
        [$xpath, $menu] = $this->menu($html);
        $labels = collect(iterator_to_array($xpath->query('./ul/li//*[contains(@class, "fi-sidebar-item-label")]', $menu)))->map(fn ($l) => trim($l->textContent))->all();
        $this->assertContains('Assessment', $labels);
        $this->assertCount(0, $xpath->query('//li[@data-group-label="Fees & Assessment"]'));
        $this->get(Assessment::getUrl())->assertOk();

        // Ticked on User Accounts, it is saved with what the page needs.
        $staff = User::factory()->create();
        app(AccountService::class)->update($this->userWithRole('super_admin'), $staff, ['username' => $staff->username, 'name' => $staff->name], [], null, [Assessment::ADVISING_PAGE]);
        $staff->refresh();
        $this->assertSame([Assessment::ADVISING_PAGE], app(AccountService::class)->tickedPages($staff));
        $this->assertTrue($staff->can('fees.view') && $staff->can('fees.assess'));

        // The registrar role has both.
        $this->assertTrue($this->userWithRole('registrar')->can(PageAccess::permission(Assessment::ADVISING_PAGE)));
    }

    public function test_fees_assessment_alone_adds_no_advising_dropdown(): void
    {
        // With only Fees & Assessment > Assessment, there is no empty Advising & Scheduling dropdown.
        $cashier = $this->userWithRole('cashier');
        $this->assertFalse($cashier->can(PageAccess::permission(Assessment::ADVISING_PAGE)));
        $this->actingAs($cashier);
        [, $menu] = $this->menu($this->get(Assessment::getUrl())->assertOk()->getContent());
        $this->assertNull($menu);
    }

    public function test_search_subject_lists_sections_offering_it_with_seats_taken(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        $bsit = $this->program('BSIT', Department::College);
        $curriculum = $this->curriculum($this->level('COL1'), TermType::FirstSemester, ['ITCC 001', 'GECC 001'], $bsit);
        $a = $this->section($this->level('COL1'), 'BSIT 1-A', $bsit, 30);
        $b = $this->section($this->level('COL1'), 'BSIT 1-B', $bsit);
        $save = fn ($section, $code, $from) => app(ClassScheduleService::class)->save([
            'term_id' => $this->firstSem->id, 'section_id' => $section->id, 'subject_id' => Subject::query()->where('code', $code)->value('id'),
            'curriculum_id' => $curriculum->id, 'days' => ['M', 'W'], 'time_from' => $from, 'time_to' => date('H:i', strtotime($from) + 3600), 'offering_type' => 'regular',
        ]);
        $itccA = $save($a, 'ITCC 001', '08:00');
        $itccB = $save($b, 'ITCC 001', '10:00');
        $gecc = $save($a, 'GECC 001', '09:00');
        app(EnrollmentService::class)->enroll(Student::factory()->create(['curriculum_id' => $curriculum->id]), $this->firstSem, $this->level('COL1'), $bsit, $a);

        $this->assertSame([1, 0], [SearchSubject::taking($itccA), SearchSubject::taking($itccB)]);

        Livewire::test(SearchSubject::class)
            ->searchTable('ITCC')
            ->assertCanSeeTableRecords([$itccA, $itccB])
            ->assertCanNotSeeTableRecords([$gecc])
            ->assertSee('1 / 30');
    }
}
