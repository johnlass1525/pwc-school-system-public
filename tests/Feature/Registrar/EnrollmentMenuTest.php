<?php

namespace Tests\Feature\Registrar;

use App\Modules\Registrar\Filament\Resources\Enrollments\EnrollmentResource;
use DOMDocument;
use DOMXPath;

/** The Enrollment menu: Advise a student (the enrollments list) and the pages used while enrolling. */
class EnrollmentMenuTest extends RegistrarTestCase
{
    /** @return array<string, array<int, string>> group label => item labels, in sidebar order */
    private function sidebarGroups(string $html): array
    {
        $document = new DOMDocument;
        $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $groups = [];
        foreach ($xpath->query('//li[@data-group-label]') as $group) {
            $labels = [];
            foreach ($xpath->query('.//*[contains(concat(" ", normalize-space(@class), " "), " fi-sidebar-item-label ")]', $group) as $label) {
                $labels[] = trim($label->textContent);
            }
            $groups[$group->getAttribute('data-group-label')] = $labels;
        }

        return $groups;
    }

    public function test_enrollment_menu_holds_advising_and_class_program_pages(): void
    {
        $this->actingAs($this->userWithRole('super_admin'));

        $response = $this->get(EnrollmentResource::getUrl('index'))->assertOk()->assertSee('Advise a student');
        $groups = $this->sidebarGroups($response->getContent());

        // Then the dropdowns: Advising & Scheduling (Advise a student), Change of Subjects, Statistics, Reports.
        $this->assertSame([
            'Sections & class lists', 'Class Programs', 'New Class Program/Sections', 'Use Previous Class Program',
        ], array_slice($groups['Enrollment'], 0, 4));
        $this->assertContains('Subjects Faculty Can Teach', $groups['Enrollment']);
        $this->assertContains('Advise a student', $groups['Enrollment']);
        $this->assertContains('Change of Subjects', $groups['Enrollment']);
        $this->assertContains('Statistics', $groups['Enrollment']);
        $this->assertContains('Reports', $groups['Enrollment']);
        foreach (['Advise a student', 'Add', 'New Class Program/Sections', 'Subjects Faculty Can Teach'] as $moved) {
            $this->assertNotContains($moved, $groups['Registrar'] ?? []);
        }
        $this->assertContains('Grade Sheets', $groups['Registrar']); // in the Grades dropdown

        // Enrollment comes right before Registrar.
        $order = array_keys($groups);
        $this->assertSame(array_search('Registrar', $order, true) - 1, array_search('Enrollment', $order, true));
    }

    public function test_grades_is_a_dropdown_in_the_registrar_menu(): void
    {
        $this->actingAs($this->userWithRole('super_admin'));
        $html = $this->get(EnrollmentResource::getUrl('index'))->assertOk()->getContent();
        $registrar = $this->sidebarGroups($html)['Registrar'];
        $start = array_search('Grades', $registrar, true);

        $this->assertNotFalse($start);
        $this->assertSame(['Grading System', 'Grade Sheets', 'Grade Sheets Final Report', 'Grade Releasing', 'Grade Certification',
            'Grade Sheets Verification', 'Grade Modification', 'Convert INC to Failed Grade'], array_slice($registrar, $start + 1, 8));
        $this->assertSame(1, preg_match('/<li[^>]*data-sidebar-section="grades"/', $html));
    }

    public function test_fee_maintenance_and_registrar_setup_are_dropdowns_inside_their_menus(): void
    {
        $this->actingAs($this->userWithRole('super_admin'));
        $html = $this->get(EnrollmentResource::getUrl('index'))->assertOk()->getContent();
        $groups = $this->sidebarGroups($html);

        $this->assertArrayNotHasKey('Fee maintenance', $groups);
        $this->assertArrayNotHasKey('Registrar setup', $groups);

        $fees = $groups['Fees & Assessment'];
        $start = array_search('Fee maintenance', $fees, true);
        // Fees opens to its College and BED / SHS pages.
        $this->assertSame(['Fees', 'College', 'BED / SHS', 'Excluded subjects', 'Payment schemes', 'Fee adjustment types'], array_slice($fees, $start + 1, 6));

        $registrar = $groups['Registrar'];
        $start = array_search('Registrar setup', $registrar, true);
        $this->assertSame(['School Years', 'Grade levels & subjects', 'Programs & Strands', 'Curriculum', 'Subjects', 'Rooms'], array_slice($registrar, $start + 1, 6));

        // Both are Edtr-style dropdowns (closed here) without tree dots.
        foreach (['fee-maintenance', 'registrar-setup'] as $marker) {
            $this->assertSame(1, preg_match('/<li[^>]*data-sidebar-section="'.$marker.'"[^>]*>\s*<details(?![^>]*\sopen)[^>]*>(.*?)<\/details>/s', $html, $m), $marker);
            $this->assertStringNotContainsString('fi-sidebar-item-grouped-border', $m[1]);
        }
    }
}
