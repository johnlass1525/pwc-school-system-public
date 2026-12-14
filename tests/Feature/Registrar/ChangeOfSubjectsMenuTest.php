<?php

namespace Tests\Feature\Registrar;

use App\Modules\Accounting\Services\AssessmentService;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Filament\Pages\AddSubjects;
use App\Modules\Registrar\Filament\Pages\ChangeOfSubjects\ChangeSchedule;
use App\Modules\Registrar\Filament\Pages\ChangeOfSubjects\MoveStudents;
use App\Modules\Registrar\Filament\Pages\ChangeOfSubjects\PrintStudentLoad;
use App\Modules\Registrar\Filament\Pages\ChangeOfSubjects\ReassignUnits;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Registrar\Models\Section;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Models\SubjectChange;
use App\Modules\Registrar\Services\ChangeOfSubjectsService;
use App\Modules\Registrar\Services\ClassScheduleService;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Students\Models\Student;
use DOMDocument;
use DOMXPath;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/**
 * Enrollment > Change of Subjects: Drop/Withdraw, Add, Add Subject (Other Course), Change Schedule, Move Students,
 * Re-assign units (Lec/Lab), Print New Student Load.
 */
class ChangeOfSubjectsMenuTest extends RegistrarTestCase
{
    private Section $a;

    private Section $b;

    private Enrollment $enrollment;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->userWithRole('registrar'));
        $bsit = $this->program('BSIT', Department::College);
        $curriculum = $this->curriculum($this->level('COL1'), TermType::FirstSemester, ['ITCC 001', 'GECC 001'], $bsit);
        Subject::query()->where('code', 'ITCC 001')->update(['lec_units' => 2, 'lab_units' => 1, 'units' => 3]);
        $this->a = $this->section($this->level('COL1'), 'BSIT 1-A', $bsit);
        $this->b = $this->section($this->level('COL1'), 'BSIT 1-B', $bsit, 2);
        $schedule = fn (Section $s, string $code, array $days, string $from) => app(ClassScheduleService::class)->save([
            'term_id' => $this->firstSem->id, 'section_id' => $s->id, 'subject_id' => Subject::query()->where('code', $code)->value('id'),
            'curriculum_id' => $curriculum->id, 'days' => $days, 'time_from' => $from, 'time_to' => date('H:i', strtotime($from) + 3600), 'offering_type' => 'regular',
        ]);
        $schedule($this->a, 'ITCC 001', ['M', 'W'], '08:00');
        $schedule($this->a, 'GECC 001', ['M', 'W'], '09:00');
        $schedule($this->b, 'ITCC 001', ['T', 'TH'], '13:00');
        $schedule($this->b, 'GECC 001', ['M', 'W'], '09:00'); // clashes with nothing new, same time as A's

        $this->enrollment = app(EnrollmentService::class)->enroll(Student::factory()->create(['curriculum_id' => $curriculum->id]), $this->firstSem, $this->level('COL1'), $bsit, $this->a);
    }

    private function line(string $code): EnrollmentSubject
    {
        return $this->enrollment->subjects()->with(['subject', 'enrollment'])->whereHas('subject', fn ($q) => $q->where('code', $code))->sole();
    }

    public function test_dropdown_lists_the_change_of_subjects_pages_above_statistics(): void
    {
        $html = $this->get(ChangeSchedule::getUrl())->assertOk()->getContent();
        $document = new DOMDocument;
        $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $menu = $xpath->query('//li[@data-sidebar-section="change-of-subjects"]/details')->item(0);
        $this->assertTrue($menu->hasAttribute('open'));
        $labels = collect(iterator_to_array($xpath->query('./ul/li//*[contains(@class, "fi-sidebar-item-label")]', $menu)))->map(fn ($l) => trim($l->textContent))->all();
        $this->assertSame(['Drop/Withdraw', 'Add', 'Add Subject (Other Course)', 'Change Schedule', 'Move Students', 'Re-assign units (Lec/Lab)', 'Print New Student Load'], $labels);

        $sections = collect(iterator_to_array($xpath->query('//li[@data-group-label="Enrollment"]//li[@data-sidebar-section]')))->map->getAttribute('data-sidebar-section')->all();
        $this->assertSame(['rooms-monitoring', 'class-programs', 'faculty', 'advising-scheduling', 'change-of-subjects', 'statistics', 'reports'], $sections);

        // Other course: Add opens without the student's own course picked.
        Livewire::withQueryParams(['other' => 1, 'enrollment' => $this->enrollment->id])->test(AddSubjects::class)
            ->assertSet('otherCourse', true)
            ->assertSet('data.program_id', null)
            ->assertSee('Change of subjects: add subject (other course)');
        Livewire::withQueryParams(['enrollment' => $this->enrollment->id])->test(AddSubjects::class)
            ->assertSet('data.program_id', $this->enrollment->program_id);
    }

    public function test_change_schedule_moves_a_subject_to_another_section(): void
    {
        Livewire::withQueryParams(['enrollment' => $this->enrollment->id])->test(ChangeSchedule::class)
            // Click the subject: the popup offers the other sections that schedule it; pick one.
            ->assertSee('ITCC 001')
            ->callAction('chooseSection', ['section_id' => $this->b->id], ['line' => $this->line('ITCC 001')->id])
            ->assertHasNoActionErrors()
            ->assertSet('data.line_id', $this->line('ITCC 001')->id)
            ->assertSet('data.section_id', $this->b->id)
            ->fillForm(['reason' => 'Works mornings'])
            ->call('change')
            ->assertHasNoFormErrors();

        $this->assertSame($this->b->id, $this->line('ITCC 001')->section_id);
        $this->assertSame('schedule', SubjectChange::query()->latest('id')->value('action'));

        // Same section again is refused.
        $this->expectException(ValidationException::class);
        app(ChangeOfSubjectsService::class)->changeSchedule($this->line('ITCC 001'), $this->b, 'Again please');
    }

    public function test_reassign_units_counts_lecture_or_lab_only_for_load_and_tuition(): void
    {
        $service = app(ChangeOfSubjectsService::class);
        $this->assertSame(6.0, $service->load($this->enrollment));

        Livewire::withQueryParams(['enrollment' => $this->enrollment->id])->test(ReassignUnits::class)
            ->fillForm(['line_id' => $this->line('ITCC 001')->id, 'part' => 'lab', 'reason' => 'Lecture credited'])
            ->call('reassign')
            ->assertHasNoFormErrors();

        $line = $this->line('ITCC 001');
        $this->assertSame(['lab', 'Lab only', 1.0], [$line->part, $line->partLabel(), $line->unitsEnrolled()]);
        $this->assertSame(4.0, $service->load($this->enrollment->fresh()));
        $this->assertSame(4.0, app(AssessmentService::class)->tuitionUnits($this->enrollment->fresh()));
        $this->assertSame(['part', 'lab'], [SubjectChange::query()->latest('id')->value('action'), SubjectChange::query()->latest('id')->value('remark')]);

        // A part the subject doesn't have is refused (GECC 001 has no lab units).
        $this->expectException(ValidationException::class);
        $service->setPart($this->line('GECC 001'), 'lab', 'Lab only please');
    }

    public function test_move_students_between_sections_with_room(): void
    {
        $other = app(EnrollmentService::class)->enroll(Student::factory()->create(['curriculum_id' => $this->enrollment->curriculum_id]), $this->firstSem, $this->level('COL1'), $this->enrollment->program, $this->a);
        $third = app(EnrollmentService::class)->enroll(Student::factory()->create(['curriculum_id' => $this->enrollment->curriculum_id]), $this->firstSem, $this->level('COL1'), $this->enrollment->program, $this->a);

        // BSIT 1-B holds 2: three students don't fit.
        try {
            app(ChangeOfSubjectsService::class)->moveStudents($this->a, $this->b, [$this->enrollment->id, $other->id, $third->id], 'Balancing sections');
            $this->fail('Moved more students than the section holds');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('has room for 2 more', $e->errors()['to_section_id'][0]);
        }

        Livewire::test(MoveStudents::class)
            ->fillForm(['term_id_year' => '2026-2027', 'term_id' => $this->firstSem->id, 'from_section_id' => $this->a->id])
            // The sections it can move to are listed; clicking one shows its schedule and selects it.
            ->assertSee('BSIT 1-B')
            ->callAction('chooseToSection', [], ['section' => $this->b->id])
            ->assertSet('data.to_section_id', $this->b->id)
            ->fillForm(['enrollment_ids' => [$this->enrollment->id, $other->id], 'reason' => 'Balancing sections'])
            ->call('move')
            ->assertHasNoFormErrors();

        $this->assertSame([$this->b->id, $this->b->id, $this->a->id], [$this->enrollment->fresh()->section_id, $other->fresh()->section_id, $third->fresh()->section_id]);
        $this->assertStringContainsString('Moved from BSIT 1-A to BSIT 1-B', $this->enrollment->fresh()->remarks);
    }

    public function test_print_new_student_load(): void
    {
        $page = Livewire::withQueryParams(['enrollment' => $this->enrollment->id])->test(PrintStudentLoad::class)
            ->assertSee('ITCC 001')
            ->assertSee('Lecture + Lab')
            ->callAction('print')
            ->assertNotified('Printout ready');

        $payload = (fn () => $this->printPayload())->call($page->instance());
        $this->assertSame('registrar::change-of-subjects.load', $payload['view']);
        $this->assertCount(2, $payload['data']['rows']);
        $this->assertSame($this->enrollment->student->student_no, $payload['data']['student']['no']);
    }
}
