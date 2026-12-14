<?php

namespace Tests\Feature\Registrar;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Filament\Pages\Statistics\EnrollmentComparison;
use App\Modules\Registrar\Filament\Pages\Statistics\Enrollees;
use App\Modules\Registrar\Filament\Pages\Statistics\RoomStatistics;
use App\Modules\Registrar\Filament\Pages\Statistics\SubjectStatistics;
use App\Modules\Registrar\Filament\Pages\Statistics\SubjectsSchedule;
use App\Modules\Registrar\Models\Room;
use App\Modules\Registrar\Models\SchoolYear;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Models\Term;
use App\Modules\Registrar\Services\ChangeOfSubjectsService;
use App\Modules\Registrar\Services\ClassScheduleService;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Registrar\Services\EnrollmentStatisticsService;
use App\Modules\Students\Enums\EntryStatus;
use App\Modules\Students\Enums\Sex;
use App\Modules\Students\Models\Student;
use DOMDocument;
use DOMXPath;
use Livewire\Livewire;

/** Enrollment > Statistics: enrollees, enrollment comparison, subjects, subjects schedule and rooms. */
class EnrollmentStatisticsTest extends RegistrarTestCase
{
    private Term $lastFirst;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->userWithRole('registrar'));

        $bsit = $this->program('BSIT', Department::College);
        $this->curriculum($this->level('COL1'), TermType::FirstSemester, ['ITCC 001', 'GECC 001'], $bsit);
        $this->curriculum($this->level('G7'), TermType::FullYear, ['MATH7']);
        Subject::query()->where('code', 'ITCC 001')->update(['min_students' => 3, 'max_students' => 40]);
        $section = $this->section($this->level('COL1'), 'BSIT 1-A', $bsit, 30);
        $room = Room::query()->create(['building' => 'Main', 'code' => '201', 'type' => 'classroom', 'capacity' => 40]);
        Room::query()->create(['building' => 'Main', 'code' => '202', 'type' => 'classroom']);
        app(ClassScheduleService::class)->save([
            'term_id' => $this->firstSem->id, 'section_id' => $section->id, 'subject_id' => Subject::query()->where('code', 'ITCC 001')->value('id'),
            'days' => ['M', 'W', 'F'], 'time_from' => '08:00', 'time_to' => '09:30', 'room_id' => $room->id, 'offering_type' => 'regular',
        ]);

        // Last school year: one BSIT student, who comes back this year (old student).
        $last = SchoolYear::query()->create(['name' => '2025-2026', 'starts_on' => '2025-06-15', 'ends_on' => '2026-04-30']);
        $this->lastFirst = $last->terms()->create(['type' => TermType::FirstSemester, 'enrollment_open' => true]);
        $service = app(EnrollmentService::class);
        $returning = Student::factory()->create(['sex' => Sex::Male, 'entry_status' => EntryStatus::New]);
        $service->enroll($returning, $this->lastFirst, $this->level('COL1'), $bsit);

        $service->enroll($returning, $this->firstSem, $this->level('COL1'), $bsit, $section);
        $newOne = $service->enroll(Student::factory()->create(['sex' => Sex::Female, 'entry_status' => EntryStatus::Transferee]), $this->firstSem, $this->level('COL1'), $bsit, $section);
        $service->enroll(Student::factory()->create(['sex' => Sex::Female, 'entry_status' => EntryStatus::New]), $this->fullYear, $this->level('G7'));

        app(ChangeOfSubjectsService::class)->drop($newOne, [$newOne->subjects()->whereHas('subject', fn ($q) => $q->where('code', 'GECC 001'))->value('id')], 'dropped', 'Changed plans');
    }

    public function test_enrollees_count_by_department_and_entry(): void
    {
        $stats = app(EnrollmentStatisticsService::class)->enrollees($this->year->id);
        $this->assertSame(['total' => 3, 'male' => 1, 'female' => 2, 'new' => 2, 'old' => 1, 'block' => 3, 'irregular' => 0], $stats['totals']);
        $this->assertSame(['Junior High School', 'College'], array_keys($stats['departments']));
        $this->assertSame(2, $stats['departments']['College']['total']);
        $this->assertSame(['New student' => 2, 'Transferee' => 1], $stats['entry']);

        // One semester only: College's 1st Semester.
        $this->assertSame(2, app(EnrollmentStatisticsService::class)->enrollees($this->year->id, TermType::FirstSemester)['totals']['total']);
    }

    public function test_comparison_subjects_schedules_and_rooms(): void
    {
        $service = app(EnrollmentStatisticsService::class);

        $comparison = $service->comparison($this->lastFirst->school_year_id, TermType::FirstSemester, $this->year->id, TermType::FirstSemester);
        $this->assertSame([['level' => '1st Year College', 'course' => 'BSIT', 'first' => 1, 'second' => 2, 'change' => 1, 'percent' => 100.0]], $comparison['rows']);

        $subjects = collect($service->subjects($this->year->id, TermType::FirstSemester))->keyBy('code');
        $this->assertSame([2, 0, 1, 'Below minimum'], [$subjects['ITCC 001']['students'], $subjects['ITCC 001']['dropped'], $subjects['ITCC 001']['sections'], $subjects['ITCC 001']['flag']]);
        $this->assertSame([1, 1, 0], [$subjects['GECC 001']['students'], $subjects['GECC 001']['dropped'], $subjects['GECC 001']['sections']]);

        $schedules = $service->subjectSchedules($this->year->id, TermType::FirstSemester);
        $this->assertSame(['BSIT 1-A', 'ITCC 001', 'M-W-F 8:00 AM - 9:30 AM', '201', 2, 30],
            [$schedules[0]['section'], $schedules[0]['code'], $schedules[0]['schedule'], $schedules[0]['room'], $schedules[0]['students'], $schedules[0]['capacity']]);

        $rooms = collect($service->rooms($this->year->id, TermType::FirstSemester))->keyBy('room');
        $this->assertSame([1, 4.5, 'M-W-F'], [$rooms['201']['classes'], $rooms['201']['hours'], $rooms['201']['days']]);
        $this->assertSame(0, $rooms['202']['classes']);
    }

    public function test_pages_render_inside_the_statistics_dropdown_above_reports(): void
    {
        Livewire::test(Enrollees::class)->assertSee('Old students')->assertSee('Transferee');
        Livewire::test(EnrollmentComparison::class)->assertSee('2025-2026 1st Semester')->assertSee('+100%');
        Livewire::test(SubjectStatistics::class)->assertSee('Below minimum');
        Livewire::test(SubjectsSchedule::class)->assertSee('2 / 30');
        Livewire::test(RoomStatistics::class)->assertSee('4.5');

        $html = $this->get(Enrollees::getUrl())->assertOk()->getContent();
        $document = new DOMDocument;
        $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $menu = $xpath->query('//li[@data-sidebar-section="statistics"]/details')->item(0);
        $this->assertTrue($menu->hasAttribute('open'));
        $labels = collect(iterator_to_array($xpath->query('./ul/li//*[contains(@class, "fi-sidebar-item-label")]', $menu)))->map(fn ($l) => trim($l->textContent))->all();
        $this->assertSame(['Enrollees', 'Enrollment Comparison', 'Subjects', 'Subjects Schedule', 'Rooms'], $labels);

        $sections = collect(iterator_to_array($xpath->query('//li[@data-group-label="Enrollment"]//li[@data-sidebar-section]')))->map->getAttribute('data-sidebar-section')->all();
        $this->assertSame(['rooms-monitoring', 'class-programs', 'faculty', 'advising-scheduling', 'change-of-subjects', 'statistics', 'reports'], $sections);
    }
}
