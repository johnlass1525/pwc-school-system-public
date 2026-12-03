<?php

namespace Tests\Feature\Registrar;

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
use App\Modules\Registrar\Models\ClassSchedule;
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
        Livewire::test(ClassLists::class)
            ->assertCanSeeTableRecords([$carried($this->ana, 'ITCC 001'), $carried($this->ana, 'GECC 001'), $carried($this->ben, 'ITCC 001')])
            ->assertCanNotSeeTableRecords([$carried($this->ben, 'GECC 001')]);
        Livewire::test(StudentSchedules::class)
            ->assertSee('M-W 8:00 AM - 9:30 AM')
            ->assertSee('Not scheduled');

        Livewire::test(DroppedSubjects::class)
            ->assertCanSeeTableRecords([$carried($this->ben, 'GECC 001')])
            ->assertSee('Schedule conflict with work');

        Livewire::test(EnrollmentActivity::class)
            ->assertCanSeeTableRecords([$this->ana, $this->ben])
            ->assertSee(auth()->user()->name)   // advised by
            ->filterTable('activity', 'dropped')
            ->assertCanSeeTableRecords([$this->ben])
            ->assertCanNotSeeTableRecords([$this->ana]);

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

        Livewire::test(EnrollmentSummary::class)->assertSee('Total enrolled')->assertSee('BSIT');
        Livewire::test(PreviousSchoolSummary::class)->set('data.school_year_id', null)->assertSee('DAVAO CITY NHS');
    }

    public function test_reports_need_registrar_view(): void
    {
        $this->actingAs($this->userWithRole('cashier'));
        $this->get(EnrollmentSummary::getUrl())->assertOk();

        $this->actingAs(\App\Models\User::factory()->create());
        $this->get(EnrollmentLists::getUrl())->assertForbidden();
    }
}
