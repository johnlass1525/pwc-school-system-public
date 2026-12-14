<?php

namespace Tests\Feature\Registrar;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\EnrollmentStatus;
use App\Modules\Registrar\Enums\SubjectRemark;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Filament\Pages\MinimumSubjectCapacity;
use App\Modules\Registrar\Filament\Pages\OverrideStudentLoad;
use App\Modules\Registrar\Filament\Pages\StudentOverloadDetail;
use App\Modules\Registrar\Filament\Pages\StudentRepeater;
use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Registrar\Models\LoadOverride;
use App\Modules\Registrar\Models\MinimumSubjectCapacity as Minimum;
use App\Modules\Registrar\Models\SchoolYear;
use App\Modules\Registrar\Models\Section;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Models\Term;
use App\Modules\Registrar\Services\ChangeOfSubjectsService;
use App\Modules\Registrar\Services\EnrollmentPrintService;
use App\Modules\Registrar\Services\StudentRepeats;
use App\Modules\Students\Models\Student;
use Dompdf\FrameDecorator\AbstractFrameDecorator;
use Dompdf\FrameDecorator\Text;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;

class OverrideParametersTest extends RegistrarTestCase
{
    public function test_minimum_capacity_is_per_offering_and_counts_its_active_roster(): void
    {
        $this->actingAs($this->userWithRole('super_admin'));
        $section = $this->section($this->level('COL1'), 'A', capacity: 4);
        $other = $this->section($this->level('COL1'), 'B');
        $subject = $this->subject('TEST 101');
        $attributes = ['term_id' => $this->firstSem->id, 'section_id' => $section->id, 'subject_id' => $subject->id, 'days' => ['M']];
        $first = ClassSchedule::query()->create([...$attributes, 'component' => 'lec', 'time_from' => '08:00', 'time_to' => '09:00']);
        $second = ClassSchedule::query()->create([...$attributes, 'component' => 'lab', 'time_from' => '09:00', 'time_to' => '10:00']);

        $this->enrollment(Student::factory()->create(), $this->firstSem, $section)->subjects()->create(['subject_id' => $subject->id]);
        $this->enrollment(Student::factory()->create(), $this->firstSem, $other)->subjects()->create(['subject_id' => $subject->id, 'section_id' => $section->id]);
        $this->enrollment(Student::factory()->create(), $this->firstSem, $section)->subjects()->create(['subject_id' => $subject->id, 'remark' => SubjectRemark::Dropped]);
        $withdrawn = $this->enrollment(Student::factory()->create(), $this->firstSem, $section);
        $withdrawn->subjects()->create(['subject_id' => $subject->id]);
        $withdrawn->update(['status' => EnrollmentStatus::Withdrawn]);

        $page = Livewire::test(MinimumSubjectCapacity::class)->assertCanSeeTableRecords([$first])->assertCanNotSeeTableRecords([$second])
            ->assertTableColumnStateSet('enrolled_students', 2, $first);
        $page->callTableAction('setMinimum', $first, data: ['minimum_students' => 5])->assertHasTableActionErrors(['minimum_students']);
        $page->setTableActionData(['minimum_students' => 3])->callMountedTableAction()->assertHasNoTableActionErrors()
            ->assertTableColumnStateSet('minimum_status', 'Below minimum', $first);
        $this->assertSame(3, (int) Minimum::query()->sole()->minimum_students);
        $this->assertSame(2, app(ChangeOfSubjectsService::class)->classSize($this->firstSem->id, $section->id, $subject->id));

        $page->callTableAction('setMinimum', $first, data: ['minimum_students' => null])->assertHasNoTableActionErrors();
        $this->assertDatabaseEmpty('minimum_subject_capacities');
        $this->assertDatabaseHas('audits', ['auditable_type' => Minimum::class, 'event' => 'created']);
    }

    public function test_overload_details_reuse_the_approval_history_and_link_to_student_load(): void
    {
        $this->actingAs($this->userWithRole('super_admin'));
        $section = $this->section($this->level('COL1'));
        $enrollment = $this->enrollment(Student::factory()->create(['last_name' => 'Approval Student']), $this->firstSem, $section);
        $service = app(ChangeOfSubjectsService::class);
        $service->overrideMaxUnits($enrollment, 24, 'OL-012', 'Sample Dean', '2026-08-01');
        $service->overrideMaxUnits($enrollment->fresh(), null, 'OL-013', 'Sample Dean', '2026-08-02');
        $other = $this->enrollment(Student::factory()->create(['last_name' => 'Other Student']), $this->fullYear, $section);
        $service->overrideMaxUnits($other, 20, 'OL-014', 'Sample Dean', '2026-08-01');
        $approved = LoadOverride::query()->where('approval_no', 'OL-012')->sole();
        $reset = LoadOverride::query()->where('approval_no', 'OL-013')->sole();
        $otherApproval = LoadOverride::query()->where('approval_no', 'OL-014')->sole();

        Livewire::test(StudentOverloadDetail::class)->filterTable('semester', TermType::FirstSemester->value)
            ->searchTable('Approval Student')->assertCanSeeTableRecords([$approved, $reset])
            ->assertCanNotSeeTableRecords([$otherApproval])->assertSee(['OL-012', 'OL-013', 'Sample Dean', 'Curriculum maximum'])
            ->assertSee(OverrideStudentLoad::getUrl(['enrollment' => $enrollment->id]));
    }

    public function test_repeater_page_shows_prior_attempts_and_records_designations_without_changing_grades(): void
    {
        $this->actingAs($registrar = $this->userWithRole('super_admin'));
        $student = Student::factory()->create();
        $section = $this->section($this->level('COL1'));
        $subject = $this->subject('TEST 101');
        $other = $this->subject('TEST 102');
        $pastYear = SchoolYear::query()->create(['name' => '2025-2026', 'starts_on' => '2025-06-16', 'ends_on' => '2026-04-30']);
        $pastTerm = $pastYear->terms()->create(['type' => TermType::FirstSemester]);
        $past = $this->enrollment($student, $pastTerm, $section);
        $past->update(['status' => EnrollmentStatus::Completed]);
        $past->subjects()->create(['subject_id' => $subject->id, 'remark' => SubjectRemark::Failed, 'final_grade' => 5]);
        $current = $this->enrollment($student, $this->firstSem, $section);
        $repeat = $current->subjects()->create(['subject_id' => $subject->id]);
        $manual = $current->subjects()->create(['subject_id' => $other->id]);

        $page = Livewire::withQueryParams(['enrollment' => $current->id])->test(StudentRepeater::class)
            ->assertCanSeeTableRecords([$repeat, $manual])->assertTableColumnStateSet('repeat_status', 'Repeat from history', $repeat)
            ->assertSee($pastTerm->name)->assertTableColumnStateSet('repeat_status', null, $manual);
        $page->callTableAction('recordRepeat', $manual, data: ['reason' => 'Prior attempt at another school'])->assertHasNoTableActionErrors()
            ->assertTableColumnStateSet('repeat_status', 'Recorded repeat', $manual);
        $this->assertSame($registrar->id, $manual->fresh()->repeat_marked_by);
        $this->assertNull($manual->fresh()->final_grade);
        $this->assertDatabaseHas('audits', ['auditable_type' => EnrollmentSubject::class, 'auditable_id' => $manual->id, 'event' => 'updated']);
        $page->callTableAction('clearRepeat', $manual)->assertHasNoTableActionErrors();
        $this->assertNull($manual->fresh()->repeat_reason);
    }

    public function test_override_pages_can_be_granted_independently(): void
    {
        $staff = $this->userWithRole('teacher');
        $this->actingAs($staff);
        $detail = StudentOverloadDetail::getUrl();
        $this->get($detail)->assertForbidden();

        $staff->givePermissionTo('page.accounts.override.student_overload_detail');
        $this->get($detail)->assertOk()->assertSee($detail);
        $this->get(MinimumSubjectCapacity::getUrl())->assertForbidden();
        $this->get(StudentRepeater::getUrl())->assertForbidden();
    }

    public function test_repeating_students_list_and_print_use_the_same_school_year_and_semester(): void
    {
        $this->actingAs($registrar = $this->userWithRole('super_admin'));
        $section = $this->section($this->level('COL1'));
        $subject = $this->subject('REPEAT 101');
        $manualSubject = $this->subject('REPEAT 102');
        $manualSubject->update(['name' => 'Advanced Studies in '.str_repeat('Interdisciplinary', 5)]);
        $earlierYear = SchoolYear::query()->create(['name' => '2025-2026', 'starts_on' => '2025-06-16', 'ends_on' => '2026-04-30']);
        $earlierFirst = $earlierYear->terms()->create(['type' => TermType::FirstSemester]);
        $earlierSecond = $earlierYear->terms()->create(['type' => TermType::SecondSemester]);
        $secondSem = $this->year->terms()->create(['type' => TermType::SecondSemester]);
        $service = app(StudentRepeats::class);

        $repeater = Student::factory()->create(['last_name' => 'TermRepeater']);
        $this->enrollment($repeater, $earlierFirst, $section)->subjects()
            ->create(['subject_id' => $subject->id, 'remark' => SubjectRemark::Failed]);
        $current = $this->enrollment($repeater, $this->firstSem, $section);
        $current->subjects()->create(['subject_id' => $subject->id]);
        $manual = $current->subjects()->create(['subject_id' => $manualSubject->id]);
        $service->record($current, $manual, $registrar, 'Repeat from previous school');
        $current->update(['status' => EnrollmentStatus::Completed]);

        $passed = Student::factory()->create(['last_name' => 'PassedLater']);
        $this->enrollment($passed, $earlierFirst, $section)->subjects()
            ->create(['subject_id' => $subject->id, 'remark' => SubjectRemark::Failed]);
        $this->enrollment($passed, $earlierSecond, $section)->subjects()
            ->create(['subject_id' => $subject->id, 'remark' => SubjectRemark::Passed]);
        $this->enrollment($passed, $this->firstSem, $section)->subjects()->create(['subject_id' => $subject->id]);

        $dropped = $this->enrollment(Student::factory()->create(['last_name' => 'DroppedRepeat']), $this->firstSem, $section);
        $droppedLine = $dropped->subjects()->create(['subject_id' => $subject->id]);
        $service->record($dropped, $droppedLine, $registrar, 'Repeating subject');
        $droppedLine->update(['remark' => SubjectRemark::Dropped]);

        $later = $this->enrollment(Student::factory()->create(['last_name' => 'SecondSemesterRepeat']), $secondSem, $section);
        $service->record($later, $later->subjects()->create(['subject_id' => $subject->id]), $registrar, 'Repeating subject');
        $older = $this->enrollment(Student::factory()->create(['last_name' => 'EarlierYearRepeat']), $earlierFirst, $section);
        $service->record($older, $older->subjects()->create(['subject_id' => $manualSubject->id]), $registrar, 'Repeating subject');

        $page = Livewire::test(StudentRepeater::class)
            ->assertSee(['1 repeating student', 'TermRepeater', 'REPEAT 101', 'REPEAT 102'])
            ->assertSee(StudentRepeater::getUrl(['enrollment' => $current->id]))
            ->assertDontSee(['PassedLater', 'DroppedRepeat', 'SecondSemesterRepeat', 'EarlierYearRepeat'])
            ->set('report.term_id', $secondSem->id)
            ->assertSee('SecondSemesterRepeat')->assertDontSee('TermRepeater')
            ->set('report.term_id_year', $earlierYear->name)
            ->assertSee('Choose a school year and semester')
            ->set('report.term_id', $earlierFirst->id)
            ->assertSee('EarlierYearRepeat')->assertDontSee(['TermRepeater', 'SecondSemesterRepeat'])
            ->callAction('print')->assertNotified('Printout ready');

        $expressions = str_replace('\/', '/', collect($page->effects['xjs'])->pluck('expression')->implode("\n"));
        $this->assertSame(1, preg_match('~enrollment-report/([a-f0-9-]{36})~i', $expressions, $matches), $expressions);
        $token = $matches[1];
        $payload = Cache::get("enrollment-print:{$token}");
        $this->assertIsArray($payload);
        $this->assertSame($earlierFirst->name, $payload['subtitle']);
        $this->assertSame([$older->student->full_name], array_column(array_column($payload['rows'], 'cells'), 1));
        $this->get(route('documents.enrollment-report', $token))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertRepeaterColumnsFit($token);
        $this->actingAs($this->userWithRole('super_admin'))->get(route('documents.enrollment-report', $token))->assertNotFound();
    }

    private function assertRepeaterColumnsFit(string $token): void
    {
        foreach (['letter', 'a4'] as $paper) {
            config(['school.paper' => $paper]);
            $pdf = app(EnrollmentPrintService::class)->pdf($token);
            $headings = [];
            $pdf->getDomPDF()->setCallbacks([[
                'event' => 'begin_frame',
                'f' => function (AbstractFrameDecorator $frame) use (&$headings): void {
                    if ($frame->get_node()->nodeName === 'th') {
                        $headings[trim($frame->get_node()->textContent)] = $frame->get_border_box();
                    }

                    $cell = $frame->get_parent();
                    if ($frame instanceof Text && $cell?->get_node()->nodeName === 'td') {
                        [$textX, , $textWidth] = $frame->get_border_box();
                        [$cellX, , $cellWidth] = $cell->get_border_box();
                        $this->assertLessThanOrEqual($cellX + $cellWidth + 0.5, $textX + $textWidth, 'Text should wrap within its printed column.');
                    }
                },
            ]]);
            $pdf->output();

            $this->assertSame(['Student ID', 'Student name', 'Course / strand', 'Year level', 'Repeated subjects'], array_keys($headings));
            [$lastX, , $lastWidth] = $headings['Repeated subjects'];
            $this->assertLessThanOrEqual($pdf->getDomPDF()->getCanvas()->get_width() - 29, $lastX + $lastWidth);
        }
    }

    private function subject(string $code): Subject
    {
        return Subject::query()->create(['code' => $code, 'name' => $code, 'department' => Department::College, 'lec_units' => 3, 'lab_units' => 0, 'units' => 3]);
    }

    private function enrollment(Student $student, Term $term, Section $section): Enrollment
    {
        return Enrollment::query()->create([
            'student_id' => $student->id, 'term_id' => $term->id, 'grade_level_id' => $section->grade_level_id,
            'section_id' => $section->id, 'status' => EnrollmentStatus::Enrolled, 'enrolled_at' => now(),
        ]);
    }
}
