<?php

namespace Tests\Feature\Registrar;

use App\Models\User;
use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Filament\Pages\Reports\ClassLists;
use App\Modules\Registrar\Filament\Pages\Reports\DroppedSubjects;
use App\Modules\Registrar\Filament\Pages\Reports\EnrollmentActivity;
use App\Modules\Registrar\Filament\Pages\Reports\EnrollmentLists;
use App\Modules\Registrar\Filament\Pages\Reports\EnrollmentSummary;
use App\Modules\Registrar\Filament\Pages\Reports\PreviousSchoolSummary;
use App\Modules\Registrar\Filament\Pages\Reports\SearchStudent;
use App\Modules\Registrar\Filament\Pages\Reports\StudentMasterList;
use App\Modules\Registrar\Filament\Pages\Reports\StudentSchedules;
use App\Modules\Registrar\Filament\Pages\Reports\StudentsNotEnrolled;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Services\ChangeOfSubjectsService;
use App\Modules\Registrar\Services\ClassScheduleService;
use App\Modules\Registrar\Services\EnrollmentReportService;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Students\Enums\Sex;
use App\Modules\Students\Models\Student;
use DOMDocument;
use DOMXPath;
use Livewire\Livewire;

/** Enrollment > Reports: the ten report pages of the old system's REPORTS menu. */
class EnrollmentReportsTest extends RegistrarTestCase
{
    private Enrollment $ana;

    private Enrollment $ben;

    private Student $carlo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->userWithRole('registrar'));

        $bsit = $this->program('BSIT', Department::College);
        $this->curriculum($this->level('COL1'), TermType::FirstSemester, ['ITCC 001', 'GECC 001'], $bsit);
        $section = $this->section($this->level('COL1'), 'BSIT 1-A', $bsit);
        app(ClassScheduleService::class)->save([
            'term_id' => $this->firstSem->id, 'section_id' => $section->id, 'subject_id' => Subject::query()->where('code', 'ITCC 001')->value('id'),
            'days' => ['M', 'W'], 'time_from' => '08:00', 'time_to' => '09:30', 'offering_type' => 'regular',
        ]);

        $service = app(EnrollmentService::class);
        $this->ana = $service->enroll(Student::factory()->create(['last_name' => 'Abad', 'first_name' => 'Ana', 'sex' => Sex::Female, 'last_school' => 'Davao City NHS', 'public_school' => true]),
            $this->firstSem, $this->level('COL1'), $bsit, $section);
        $this->ben = $service->enroll(Student::factory()->create(['last_name' => 'Bautista', 'first_name' => 'Ben', 'sex' => Sex::Male, 'last_school' => 'davao city nhs']),
            $this->firstSem, $this->level('COL1'), $bsit, $section);
        $this->carlo = Student::factory()->create(['last_name' => 'Cruz', 'first_name' => 'Carlo', 'sex' => Sex::Male, 'last_school' => 'Ateneo de Davao']);

        // Ben drops GECC 001 after enrolling.
        app(ChangeOfSubjectsService::class)->drop($this->ben, [$this->ben->subjects()->whereHas('subject', fn ($q) => $q->where('code', 'GECC 001'))->value('id')], 'dropped', 'Schedule conflict with work');
    }

    public function test_reports_dropdown_lists_the_ten_reports_in_order(): void
    {
        $html = $this->get(StudentMasterList::getUrl())->assertOk()->getContent();
        $document = new DOMDocument;
        $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $menu = $xpath->query('//li[@data-sidebar-section="reports"]/details')->item(0);
        $this->assertNotNull($menu);
        $this->assertTrue($menu->hasAttribute('open'), 'Open while one of its reports is shown');
        $labels = collect(iterator_to_array($xpath->query('./ul/li//*[contains(@class, "fi-sidebar-item-label")]', $menu)))->map(fn ($l) => trim($l->textContent))->all();

        $this->assertSame([
            'List of Student not Enrolled', 'Student Master List', 'Enrollment Lists', 'Class Lists', "Students' Schedules",
            'Enrollment Summary', 'Enrollment Add/Drop/Advised by Information', 'Dropped Subject Student List',
            'Summary of Stud From Prev School', 'Search Student',
        ], $labels);
    }

    public function test_list_reports_show_the_right_students(): void
    {
        Livewire::test(StudentsNotEnrolled::class)->assertCanSeeTableRecords([$this->carlo])
            ->assertCanNotSeeTableRecords([$this->ana->student, $this->ben->student]);

        Livewire::test(StudentMasterList::class)->assertCanSeeTableRecords([$this->ana->student, $this->ben->student, $this->carlo]);

        Livewire::test(EnrollmentLists::class)->assertCanSeeTableRecords([$this->ana, $this->ben]);

        // Class lists and schedules: Ben's dropped GECC 001 is left out.
        $carried = fn (Enrollment $e, string $code) => $e->subjects()->whereHas('subject', fn ($q) => $q->where('code', $code))->sole();
        // Nothing until a subject and a section are picked; then not-validated students only when asked for.
        $gecc = $carried($this->ana, 'GECC 001');
        Livewire::test(ClassLists::class)
            ->fillForm(['include_unvalidated' => true], 'criteriaForm')
            ->assertSee('Select the subject and section')
            ->assertCanNotSeeTableRecords([$carried($this->ana, 'ITCC 001')])
            ->fillForm(['subject_id' => $gecc->subject_id, 'section_id' => 'all'], 'criteriaForm')
            ->assertCanSeeTableRecords([$gecc])
            ->assertCanNotSeeTableRecords([$carried($this->ben, 'GECC 001'), $carried($this->ana, 'ITCC 001')])
            ->fillForm(['include_unvalidated' => false], 'criteriaForm')
            ->assertCanNotSeeTableRecords([$gecc]); // not validated on ID Validation yet

        // One class: officially enrolled (validated) students only, sorted, with the class's schedule.
        $this->ana->update(['id_validated_at' => now()]);
        $itcc = $carried($this->ana, 'ITCC 001');
        Livewire::test(ClassLists::class)
            ->fillForm(['subject_id' => $itcc->subject_id, 'section_id' => 'all'], 'criteriaForm')
            ->assertSee(['Description : ', 'TOTAL STUDENTS ENROLLED IN THIS CLASS : 1', 'LIST OF STUDENTS OFFICIALLY ENROLLED'])
            ->assertCanSeeTableRecords([$itcc])
            ->assertCanNotSeeTableRecords([$carried($this->ben, 'ITCC 001'), $carried($this->ana, 'GECC 001')])
            ->fillForm(['include_unvalidated' => true, 'sort_direction' => 'desc', 'sort' => ['last_name', null, null, null]], 'criteriaForm')
            ->assertCanSeeTableRecords([$carried($this->ben, 'ITCC 001'), $itcc], inOrder: true)
            ->fillForm(['grades' => 'with_final'], 'criteriaForm')
            ->assertCanNotSeeTableRecords([$itcc]);
        // Students' Schedules: one student's subjects for the school year and term.
        Livewire::test(StudentSchedules::class)->assertDontSee('TOTAL LOAD UNITS');
        Livewire::test(StudentSchedules::class, ['studentId' => $this->ana->student_id])
            ->assertSeeInOrder(['Student Name :', 'ABAD, ANA', 'Course/Major :', 'BSIT', 'Year :', '1', 'Subject Code', 'Section &amp; Room #', 'Units Taken'], escape: false)
            ->assertSeeInOrder(['ITCC 001', 'M-W 8:00 AM - 9:30 AM', 'BSIT 1-A/TBA'])
            ->assertSee(['GECC 001', 'Not scheduled', 'TOTAL LOAD UNITS : 6.0'])
            ->assertDontSee('>Instructor<', escape: false)
            ->fillForm(['show_instructor' => true])
            ->assertSee('>Instructor<', escape: false)
            ->assertActionVisible('print');
        Livewire::test(StudentSchedules::class)->fillForm(['student_id' => $this->ben->student_id])
            ->assertSee('ITCC 001')->assertDontSee('GECC 001'); // dropped

        // Dropped Subject Student List: one row per student, grouped by college; nothing until Proceed.
        $this->ben->program->update(['name' => 'Bachelor of Science in Information Technology']);
        $report = app(EnrollmentReportService::class);
        $year = ['school_year_id' => $this->year->id, 'term_type' => TermType::FirstSemester->value];
        $this->assertSame([['COLLEGE', $this->ben->student->student_no, 'BAUTISTA, BEN', 'BACHELOR OF SCIENCE IN INFORMATION TECHNOLOGY', 'GECC 001']],
            array_map(fn ($r) => array_values($r), array_map(fn ($r) => ['college' => $r['college'], 'student_no' => $r['student_no'],
                'name' => mb_substr($r['name'], 0, 13), 'course' => $r['course'], 'subjects' => $r['subjects']], $report->droppedStudents($year))));
        $this->assertSame([], $report->droppedStudents([...$year, 'all_dropped' => true]));      // Ben still takes ITCC 001
        $this->assertSame([], $report->droppedStudents([...$year, 'to' => now()->subDay()->toDateString()]));
        $this->assertCount(1, $report->droppedStudents([...$year, 'from' => now()->toDateString(), 'search' => 'Ben Bautista']));
        $this->assertSame([], $report->droppedStudents([...$year, 'search' => 'Abad']));
        $this->assertSame([], $report->droppedStudents([...$year, 'department' => 'senior_high']));

        Livewire::test(DroppedSubjects::class)
            ->assertDontSee('BAUTISTA, BEN')
            ->assertActionHidden('print')
            ->fillForm($year)
            ->call('proceed')
            ->assertSee(['COLLEGE : COLLEGE', 'BAUTISTA, BEN', 'BACHELOR OF SCIENCE IN INFORMATION TECHNOLOGY', 'GECC 001'])
            ->assertDontSee('ABAD, ANA')
            ->assertActionVisible('print');

        // Add/Drop/Advised: one row per subject; advised load, subjects added later, subjects dropped.
        $adviser = auth()->user()->name;
        $pe = Subject::query()->create(['code' => 'PE 001', 'name' => 'PE 001', 'department' => 'college', 'units' => 2]);
        $this->ana->update(['max_units' => 12]);
        app(ChangeOfSubjectsService::class)->add($this->ana->fresh(), $pe, null, 'Added after advising');
        $report = app(EnrollmentReportService::class);
        $criteria = ['school_year_id' => $this->year->id, 'term_type' => TermType::FirstSemester->value];
        $advised = $report->addDropAdvised($criteria);
        $this->assertSame(['GECC 001', 'ITCC 001', 'GECC 001', 'ITCC 001'], array_column($advised, 'code')); // Abad, then Bautista; by code
        $this->assertSame(['COLLEGE', $this->ana->student->student_no, 'Advised', $adviser, 'BSIT - 1'],
            [$advised[0]['college'], $advised[0]['student_no'], $advised[0]['status'], $advised[0]['advised_by'], $advised[0]['course']]);
        $this->assertSame('Dropped', $advised[2]['status']); // Bautista's GECC 001
        $added = $report->addDropAdvised($criteria, 'added');
        $this->assertSame([['PE 001', 'Added', $adviser]], array_map(fn ($r) => [$r['code'], $r['status'], $r['advised_by']], $added));
        $dropped = $report->addDropAdvised($criteria, 'dropped');
        $this->assertSame([[$this->ben->student->student_no, 'GECC 001', 'Dropped', $adviser, now()->format('n/j/Y')]],
            array_map(fn ($r) => [$r['student_no'], $r['code'], $r['status'], $r['dropped_by'], $r['dropped_on']], $dropped));
        $this->assertSame([], $report->addDropAdvised([...$criteria, 'student_no' => 'no-such-id']));
        foreach (['Bautista', 'bautista, ben', 'Ben Bautista', $this->ben->student->student_no] as $search) {
            $this->assertSame([$this->ben->student->student_no], array_values(array_unique(array_column($report->addDropAdvised([...$criteria, 'student_no' => $search]), 'student_no'))), $search);
        }

        Livewire::test(EnrollmentActivity::class)
            ->assertSee(['LIST OF STUDENTS WHO WERE ADVISED SUBJECT(S)', 'ID Number', 'Advised Date', 'COLLEGE', 'ITCC 001'])
            ->assertDontSee('Date Dropped')
            ->fillForm(['show' => 'added'])
            ->assertSee(['LIST OF STUDENTS WHO ADDED SUBJECT(S)', 'PE 001'])
            ->fillForm(['show' => 'dropped'])
            ->assertSee(['LIST OF STUDENTS WHO DROPPED SUBJECT(S)', 'Dropped By', 'Date Dropped', 'GECC 001'])
            ->assertActionExists('print');

        Livewire::test(SearchStudent::class)->searchTable('Cruz')
            ->assertCanSeeTableRecords([$this->carlo])->assertCanNotSeeTableRecords([$this->ana->student]);
    }

    public function test_summaries_count_by_level_course_and_previous_school(): void
    {
        $summary = app(EnrollmentReportService::class)->enrollmentSummary($this->year->id, TermType::FirstSemester);
        $this->assertSame([['level' => '1st Year College', 'course' => 'BSIT', 'male' => 1, 'female' => 1, 'total' => 2, 'block' => 2, 'irregular' => 0]], $summary['rows']);
        $this->assertSame(2, $summary['total']['total']);

        $schools = app(EnrollmentReportService::class)->previousSchools();
        $this->assertSame(['DAVAO CITY NHS', 2, 1], [$schools[0]['school'], $schools[0]['total'], $schools[0]['public']]);
        $this->assertSame('ATENEO DE DAVAO', $schools[1]['school']);

        // Summary Report on Enrolment: nothing until Generate Report; then by course program, M / F / T per year level.
        $this->ana->program->update(['classification' => 'Baccalaureate', 'name' => 'Bachelor of Science in Information Technology']);
        $report = app(EnrollmentReportService::class)->enrolmentSummaryReport($this->year->id, TermType::FirstSemester);
        $this->assertSame('BACCALAUREATE', $report[0]['title']);
        $this->assertSame('BACHELOR OF SCIENCE IN INFORMATION TECHNOLOGY', $report[0]['rows'][0]['course']);
        $this->assertSame(['m' => 1, 'f' => 1, 't' => 2], $report[0]['rows'][0]['counts'][$this->level('COL1')->id]);
        $this->assertSame(2, $report[0]['totals']['total']);
        $this->assertSame([], app(EnrollmentReportService::class)->enrolmentSummaryReport($this->year->id, TermType::FirstSemester, foreignOnly: true));
        $this->assertSame([], app(EnrollmentReportService::class)->enrolmentSummaryReport($this->year->id, TermType::FirstSemester, asOf: now()->subYear()->toDateString()));
        $this->assertSame('COLLEGE', app(EnrollmentReportService::class)->enrolmentSummaryReport($this->year->id, TermType::FirstSemester, groupBy: 'college')[0]['title']);

        Livewire::test(EnrollmentSummary::class)
            ->assertSee('click Generate Report')
            ->assertActionHidden('print')
            ->fillForm(['school_year_id' => $this->year->id, 'semester' => TermType::FirstSemester->value])
            ->call('generate')
            ->assertSee(['Course Program: BACCALAUREATE', 'BACHELOR OF SCIENCE IN INFORMATION TECHNOLOGY', '1ST YEAR'])
            ->assertActionVisible('print')
            ->fillForm(['foreign_only' => true])
            ->call('generate')
            ->assertSee('No enrolled students');
        // Summary of enrollees from previous school: this term's enrollees only, by school, after Proceed.
        $this->ben->student->update(['entry_status' => 'transferee']);
        $this->ana->program->update(['classification' => 'Baccalaureate']);
        $criteria = ['school_year_id' => $this->year->id, 'term_type' => TermType::FirstSemester->value];
        $prev = app(EnrollmentReportService::class);
        $students = $prev->previousSchoolEnrollees($criteria);
        $this->assertSame([['DAVAO CITY NHS', 'ABAD, ANA', 'F', 'BSIT - 1', true], ['DAVAO CITY NHS', 'BAUTISTA, BEN', 'M', 'BSIT - 1', false]],
            array_map(fn ($s) => [$s['school'], implode(' ', array_slice(explode(' ', $s['name']), 0, 2)), $s['sex'], $s['course'], $s['public']], $students));
        $this->assertSame(['BAUTISTA'], array_map(fn ($s) => explode(',', $s['name'])[0], $prev->previousSchoolEnrollees([...$criteria, 'status' => 'transferee'])));
        $this->assertCount(2, $prev->previousSchoolEnrollees([...$criteria, 'classification' => 'Baccalaureate']));
        $this->assertSame([], $prev->previousSchoolEnrollees([...$criteria, 'classification' => 'Diploma']));
        $this->assertSame([], $prev->previousSchoolEnrollees([...$criteria, 'use_date' => true, 'as_of' => now()->subYear()->toDateString()]));

        Livewire::test(PreviousSchoolSummary::class)
            ->assertSee('click Proceed')
            ->assertActionHidden('print')
            ->fillForm($criteria)
            ->call('proceed')
            ->assertSee(['DAVAO CITY NHS', 'Total (1 schools)'])
            ->assertDontSee('ATENEO DE DAVAO')   // Carlo is not enrolled
            ->assertActionVisible('print')
            ->call('showDetailed')
            ->assertSee(['DETAILED REPORT', 'BSIT - 1'])
            ->call('printPerStudent')
            ->assertNotified('Printout ready');
    }

    public function test_reports_need_registrar_view(): void
    {
        // A cashier given the report page (cashiers have no Enrollment pages of their own).
        $this->actingAs($this->userWithRole('cashier')->givePermissionTo(PageAccess::permission('registrar.enrollment_summary')));
        $this->get(EnrollmentSummary::getUrl())->assertOk();

        $this->actingAs(User::factory()->create());
        $this->get(EnrollmentLists::getUrl())->assertForbidden();
    }
}
