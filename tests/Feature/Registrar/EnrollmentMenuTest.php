<?php

namespace Tests\Feature\Registrar;

use App\Modules\Registrar\Filament\Pages\CrossEnroleeGradeEncoding;
use App\Modules\Registrar\Filament\Pages\EntranceDataPage;
use App\Modules\Registrar\Filament\Pages\OldStudentData\OldStudentDataManagement;
use App\Modules\Registrar\Filament\Pages\RegistrarReports\SecondCourseInfo;
use App\Modules\Registrar\Filament\Pages\RegistrarReports\TopStudents;
use App\Modules\Registrar\Filament\Pages\Reports\EnrollmentLists;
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
        // Rooms Monitoring first, like the old system's ROOMS MONITORING menu, with Rooms (from Registrar setup) as Maintenance.
        $this->assertSame([
            'Sections & class lists', 'Rooms Monitoring', 'Maintenance', 'Assignments', 'View Room Schedule', 'Room Listings', 'Reserve Room (for Activity)',
            'Class Programs', 'New Class Program/Sections', 'Use Previous Class Program',
        ], array_slice($groups['Enrollment'], 0, 10));
        $this->assertNotContains('Rooms', $groups['Registrar']);
        $this->assertContains('Subjects Faculty Can Teach', $groups['Enrollment']);
        $this->assertContains('Advise a student', $groups['Enrollment']);
        $this->assertContains('Change of Subjects', $groups['Enrollment']);
        $this->assertContains('Statistics', $groups['Enrollment']);
        $this->assertContains('Reports', $groups['Enrollment']);
        foreach (['Advise a student', 'Add', 'New Class Program/Sections', 'Subjects Faculty Can Teach'] as $moved) {
            $this->assertNotContains($moved, $groups['Registrar'] ?? []);
        }
        $this->assertContains('Grade Sheets', $groups['Registrar']); // in the Grades dropdown

        $this->assertSame([
            '', 'Admission', 'Enrollment', 'Fees & Assessment', 'Registrar', 'HR', 'Edtr', 'Accounting', 'Payroll', 'Asset & Inventory', 'System Administration',
        ], array_keys($groups));
        $this->assertSame(['Dashboard'], $groups['']);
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

    public function test_fee_maintenance_curriculum_and_registrar_setup_are_dropdowns_inside_their_menus(): void
    {
        $this->actingAs($this->userWithRole('super_admin'));
        $html = $this->get(EnrollmentResource::getUrl('index'))->assertOk()->getContent();
        $groups = $this->sidebarGroups($html);

        $this->assertArrayNotHasKey('Fee maintenance', $groups);
        $this->assertArrayNotHasKey('Registrar setup', $groups);

        $fees = $groups['Fees & Assessment'];
        $start = array_search('Fee maintenance', $fees, true);
        // Fees opens to its College and BED / SHS pages.
        $this->assertSame(['Fees', 'College', 'BED / SHS', 'Tuition list', 'Excluded subjects', 'Payment schemes', 'Fee adjustment types'], array_slice($fees, $start + 1, 7));

        $registrar = $groups['Registrar'];
        $start = array_search('Registrar setup', $registrar, true);
        $this->assertSame('School Years', $registrar[$start + 1]);
        $this->assertNotContains('Rooms', $registrar); // moved to Enrollment > Rooms Monitoring as Maintenance

        // Curriculum dropdown, like the old system's CURRICULUM menu.
        $this->assertArrayNotHasKey('Curriculum', $groups);
        $start = array_search('Curriculum', $registrar, true);
        $this->assertSame(['Courses & Strands', 'Grade/Year levels', 'Subject Maintenance', 'Subjects Without Credit Unit', 'Courses Curriculum',
            'Copy/Delete Curriculum', 'List of Course Offering Subject'], array_slice($registrar, $start + 1, 7));

        // All are Edtr-style dropdowns (closed here) without tree dots.
        foreach (['fee-maintenance', 'registrar-setup', 'curriculum'] as $marker) {
            $this->assertSame(1, preg_match('/<li[^>]*data-sidebar-section="'.$marker.'"[^>]*>\s*<details(?![^>]*\sopen)[^>]*>(.*?)<\/details>/s', $html, $m), $marker);
            $this->assertStringNotContainsString('fi-sidebar-item-grouped-border', $m[1]);
        }
    }

    public function test_registrar_menu_follows_the_old_registrar_management_menu(): void
    {
        $this->actingAs($this->userWithRole('super_admin'));
        $html = $this->get(EnrollmentResource::getUrl('index'))->assertOk()->getContent();
        $registrar = $this->sidebarGroups($html)['Registrar'];

        // Top-level items (dropdowns and single pages) in the old order; pages not built yet are listed greyed out.
        $topLevel = ['Curriculum', 'Subject Accreditation', 'Grades', 'Old Student Data Mgmt', 'Entrance Data', 'TOR Encoding',
            'Transferee Info Maintenance', 'Cross-Enrolee Grade Encoding', 'Subject Units Creditation', 'Second Course Info Mgmt',
            'Residency Status', 'Student Course Evaluation', 'ID Validation', 'Graduates', 'Reports', 'Admission Requirements',
            'Top Students', 'Override student load', 'Registrar setup'];
        $positions = array_map(fn (string $label) => array_search($label, $registrar, true), $topLevel);
        $this->assertNotContains(false, $positions);
        $sorted = $positions;
        sort($sorted);
        $this->assertSame($sorted, $positions);

        $this->assertSame(['Schools Accredited'], array_slice($registrar, array_search('Subject Accreditation', $registrar, true) + 1, 1));
        $this->assertSame(['Graduates Management', 'Candidates for Graduation', 'Search Records'],
            array_slice($registrar, array_search('Graduates', $registrar, true) + 1, 3));
        $reports = array_search('Reports', $registrar, true);
        $this->assertSame(['Message System', 'Enrollment List', 'Enrollment Reports'], array_slice($registrar, $reports + 1, 3));
        $this->assertContains('Issued documents', array_slice($registrar, $reports + 1, 13));
        $this->assertSame(1, preg_match('/<li[^>]*data-sidebar-section="registrar-reports"/', $html));

        // Every old Registrar page is built: none greyed out, each links to its page.
        $this->assertSame(0, preg_match('/pwc-sidebar-unavailable">\s*(<svg.*?<\/svg>)?\s*<span class="fi-sidebar-item-label"[^>]*>(Second Course Info Mgmt|Residency Status|Top Students)</s', $html));
        $this->assertStringContainsString('href="'.SecondCourseInfo::getUrl().'"', $html);
        $this->assertStringContainsString('href="'.TopStudents::getUrl().'"', $html);
        $this->assertStringContainsString('href="'.EnrollmentLists::getUrl().'"', $html);
        $this->assertStringContainsString('href="'.OldStudentDataManagement::getUrl().'"', $html);
        $this->assertStringContainsString('href="'.EntranceDataPage::getUrl().'"', $html);
        $this->assertStringContainsString('href="'.CrossEnroleeGradeEncoding::getUrl().'"', $html);
    }

    public function test_registrar_staff_see_every_registrar_page(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        $html = $this->get(EnrollmentResource::getUrl('index'))->assertOk()->getContent();
        $registrar = $this->sidebarGroups($html)['Registrar'];

        foreach (['Curriculum', 'Grades', 'Old Student Data Mgmt', 'Entrance Data', 'Transferee Info Maintenance', 'Cross-Enrolee Grade Encoding',
            'Subject Units Creditation', 'Second Course Info Mgmt', 'Residency Status', 'Student Course Evaluation', 'Top Students'] as $page) {
            $this->assertContains($page, $registrar);
        }
        $this->assertSame(['Schools Accredited'], array_slice($registrar, array_search('Subject Accreditation', $registrar, true) + 1, 1));
        $this->assertSame(['Multiple Remarks Encoding'], array_slice($registrar, array_search('TOR Encoding', $registrar, true) + 1, 1));
        $this->assertSame(['Confirm Enrollment and Print Reg Form'], array_slice($registrar, array_search('ID Validation', $registrar, true) + 1, 1));
        $graduates = array_search('Graduates', $registrar, true);
        $this->assertSame(['Graduates Management', 'Candidates for Graduation', 'Search Records'], array_slice($registrar, $graduates + 1, 3));
        $this->assertSame(['Message System', 'Enrollment List', 'Enrollment Reports', 'Certificate of Enrolment and Billing (CHED)', 'TESDA Reports',
            'Promotional Report', 'Records of Candidate for Graduation', 'Official Transcript of Records of Candidate for Graduation',
            'Official Transcript of Records', 'List of Students Per Grades Status', 'Grade Encoding Status', 'Students Info from GSPIS', 'Issued documents'],
            array_slice($registrar, array_search('Reports', $registrar, true) + 1, 13));
        $this->assertSame(['Admission Requirements', 'Student Admission', 'Copy Requirements', 'Admission Requirements Report'],
            array_slice($registrar, array_search('Admission Requirements', $registrar, true) + 1, 4));
    }
}
