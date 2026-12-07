<?php

namespace Tests\Feature\HR;

use App\Models\User;
use App\Modules\Accounts\Services\AccountService;
use App\Modules\HR\Filament\Resources\FacultyEvaluations\FacultyEvaluationResource;
use App\Modules\HR\Filament\Resources\FacultyEvaluations\Pages\ManageFacultyEvaluations;
use App\Modules\HR\Filament\Resources\FacultyQuestionnaires\FacultyQuestionnaireResource;
use App\Modules\HR\Filament\Resources\FacultyQuestionnaires\Pages\CreateFacultyQuestionnaire;
use App\Modules\HR\Filament\Resources\FacultyQuestionnaires\Pages\EditFacultyQuestionnaire;
use App\Modules\HR\Filament\Resources\FacultyQuestionnaires\Pages\ListFacultyQuestionnaires;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\FacultyEvaluation;
use App\Modules\HR\Models\FacultyQuestionnaire;
use App\Modules\HR\Models\Position;
use App\Modules\HR\Services\FacultyEvaluationService;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\EnrollmentStatus;
use App\Modules\Registrar\Enums\SubjectRemark;
use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\Section;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Students\Models\Student;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\Repeater;
use Livewire\Livewire;
use Tests\Feature\Registrar\RegistrarTestCase;

class FacultyEvaluationTest extends RegistrarTestCase
{
    public function test_hrd_can_preview_the_imported_questionnaire_and_manage_an_evaluation(): void
    {
        $this->actingAs($this->userWithRole('hr_officer'));
        $schedule = $this->scheduledClass();
        $this->assertDatabaseCount('faculty_evaluations', 0);

        $this->get(FacultyEvaluationResource::getUrl())->assertOk()->assertSee('New evaluation')->assertSee('Questionnaires');
        $original = FacultyQuestionnaire::query()->sole();
        $this->assertTrue($original->isLocked());
        $previewAction = TestAction::make('preview')->table($original);
        $preview = Livewire::test(ListFacultyQuestionnaires::class)->mountAction($previewAction)
            ->assertActionMounted($previewAction);
        $questionnaire = $preview->instance()->getMountedAction()->getModalContent()->render();
        $this->assertSame('STUDENT’S PERCEPTIONS OF FACULTY PERFORMANCE IN CLASS', $original->title);
        $this->assertStringContainsString('What are the strengths of the teacher in teaching this course?', $questionnaire);

        $page = Livewire::test(ManageFacultyEvaluations::class)
            ->callAction('create', data: $this->evaluationData($schedule))
            ->assertHasNoActionErrors();

        $evaluation = FacultyEvaluation::query()->sole();
        $this->assertSame($schedule->instructor_id, $evaluation->instructor_id);
        $this->assertSame($schedule->section_id, $evaluation->section_id);
        $this->assertSame($original->id, $evaluation->faculty_questionnaire_id);
        $this->assertSame('Open', $evaluation->availability());
        $this->assertCount(7, $evaluation->questionnaire()['groups']);
        $this->assertCount(45, $this->answers($evaluation));

        $page->callAction(TestAction::make('edit')->table($evaluation), data: ['is_published' => false])
            ->assertHasNoActionErrors();
        $this->assertSame('Unpublished', $evaluation->fresh()->availability());

        $page->callAction(TestAction::make('delete')->table($evaluation))->assertHasNoActionErrors();
        $this->assertSoftDeleted($evaluation);
        $this->get(route('faculty-evaluation.results', $evaluation))->assertOk();
    }

    public function test_only_hrd_can_open_evaluation_management_and_scores(): void
    {
        $evaluation = $this->publish($this->scheduledClass());
        $urls = [
            FacultyEvaluationResource::getUrl(), route('faculty-evaluation.results', $evaluation),
            FacultyQuestionnaireResource::getUrl(), FacultyQuestionnaireResource::getUrl('create'),
        ];

        foreach ($urls as $url) {
            $this->get($url)->assertRedirect('/admin/login');
        }

        foreach (['teacher', 'school_head', 'payroll_officer', 'super_admin'] as $role) {
            $this->actingAs($this->userWithRole($role));
            foreach ($urls as $url) {
                $this->get($url)->assertForbidden();
            }
        }

        $hrdAssistant = $this->userWithRole('school_head');
        Employee::factory()->create([
            'user_id' => $hrdAssistant->id,
            'position_id' => Position::query()->create(['title' => 'HRD Administrative Assistant'])->id,
        ]);

        $this->actingAs($hrdAssistant);
        foreach ($urls as $url) {
            $this->get($url)->assertOk();
        }

        $clerk = User::factory()->create(['username' => 'evaluation-clerk']);
        $employee = Employee::factory()->create([
            'user_id' => $clerk->id,
            'position_id' => Position::query()->create(['title' => 'HRD Clerk'])->id,
        ]);
        app(AccountService::class)->update(
            $this->userWithRole('super_admin'), $clerk, ['username' => $clerk->username, 'name' => $clerk->name],
            [], employeeId: $employee->id, pages: ['hr.evaluations'],
        );

        $this->actingAs($clerk->fresh());
        $this->get(FacultyEvaluationResource::getUrl())->assertOk();
        $this->get(route('faculty-evaluation.results', $evaluation))->assertOk();
        $this->get(FacultyQuestionnaireResource::getUrl())->assertForbidden();
        $this->assertFalse(auth()->user()->can('hr.approve_leave'));
    }

    public function test_hrd_builds_edits_and_locks_a_questionnaire_for_a_new_evaluation(): void
    {
        $this->actingAs($this->userWithRole('hr_officer'));
        $this->get(FacultyQuestionnaireResource::getUrl('create'))->assertOk()
            ->assertSee('Save questionnaire')->assertSee('Question groups')->assertSee('pwc-evaluation-section');

        Repeater::fake();
        $payload = [
            'title' => 'Classroom feedback',
            'instructions' => 'Tell us about your class.',
            'groups' => [
                ['title' => 'Teaching', 'questions' => [
                    ['text' => 'Lessons were clear.', 'type' => 'rating', 'required' => true],
                ]],
                ['title' => 'Suggestions', 'questions' => [
                    ['text' => 'What would help you learn?', 'type' => 'text', 'required' => false],
                ]],
            ],
        ];

        Livewire::test(CreateFacultyQuestionnaire::class)->fillForm($payload)->call('create')
            ->assertHasNoFormErrors()->assertRedirect(FacultyQuestionnaireResource::getUrl());

        $draft = FacultyQuestionnaire::query()->where('title', $payload['title'])->sole();
        $this->assertFalse($draft->isLocked());
        $this->assertSame(2, $draft->questionCount());
        $this->assertSame([1], array_keys($draft->groups[0]['questions']));
        $this->assertSame([2], array_keys($draft->groups[1]['questions']));

        $schedule = $this->scheduledClass();
        $assignment = $this->evaluationData($schedule, ['faculty_questionnaire_id' => $draft->id]);
        Livewire::test(ManageFacultyEvaluations::class)->callAction('create', data: $assignment)
            ->assertHasActionErrors(['faculty_questionnaire_id']);
        $this->assertDatabaseCount('faculty_evaluations', 0);

        Livewire::test(EditFacultyQuestionnaire::class, ['record' => $draft->id])
            ->fillForm(['title' => 'Teaching and learning feedback'])->call('save')->assertHasNoFormErrors();

        Livewire::test(ListFacultyQuestionnaires::class)->callAction(TestAction::make('lock')->table($draft))
            ->assertHasNoActionErrors()->assertNotified('Questionnaire locked');
        $this->assertTrue($draft->fresh()->isLocked());
        $this->get(FacultyQuestionnaireResource::getUrl('edit', ['record' => $draft]))->assertForbidden();

        Livewire::test(ManageFacultyEvaluations::class)->callAction('create', data: $assignment)->assertHasNoActionErrors();
        $evaluation = FacultyEvaluation::query()->sole();
        $this->assertSame($draft->id, $evaluation->faculty_questionnaire_id);
        $this->assertSame('Teaching and learning feedback', $evaluation->questionnaire()['title']);

        $student = Student::factory()->create();
        $this->enroll($student, $schedule);
        $this->post(route('student-evaluation.sign-in'), ['student_no' => $student->student_no]);
        $form = route('student-evaluation.show', $evaluation);
        $this->get($form)->assertOk()->assertSee('Lessons were clear.')->assertSee('What would help you learn?');
        $submit = route('student-evaluation.submit', $evaluation);
        $this->from($form)->post($submit, ['answers' => [2 => 'More hands-on examples.']])
            ->assertSessionHasErrors('answers.1');
        $this->post($submit, ['answers' => [1 => 4]])->assertSessionHas('status', 'Your evaluation was submitted.');
        $this->get(route('faculty-evaluation.results', $evaluation))->assertOk()->assertSee('4.00 / 5');
    }

    public function test_hrd_selects_an_instructor_for_an_unassigned_class(): void
    {
        $this->actingAs($this->userWithRole('hr_officer'));
        $schedule = $this->scheduledClass();
        $instructor = $schedule->instructor;
        $schedule->update(['instructor_id' => null]);

        $page = Livewire::test(ManageFacultyEvaluations::class);
        $page->callAction('create', data: $this->evaluationData($schedule))
            ->assertHasActionErrors(['instructor_id' => 'required']);
        $page->set('mountedActions.0.data.instructor_id', $instructor->id)
            ->callMountedAction()->assertHasNoActionErrors();

        $this->assertSame($instructor->id, FacultyEvaluation::query()->sole()->instructor_id);
        $this->assertNull($schedule->fresh()->instructor_id);
    }

    public function test_student_number_sign_in_only_opens_published_evaluations_for_the_students_effective_class(): void
    {
        $schedule = $this->scheduledClass();
        $otherSection = $this->section($this->level('COL1'), 'COL 1-B');
        $otherSchedule = $this->scheduledClass($schedule->subject, $otherSection);
        $evaluation = $this->publish($schedule, ['title' => 'Assigned class']);
        $other = $this->publish($otherSchedule, ['title' => 'Other class']);
        $this->publish($schedule, ['title' => 'Draft class', 'is_published' => false]);
        $this->publish($schedule, ['title' => 'Closed class', 'opens_on' => today()->subDays(2), 'closes_on' => today()->subDay()]);
        $student = Student::factory()->create();
        $enrollment = $this->enroll($student, $otherSchedule);
        $subject = $enrollment->subjects()->sole();
        $subject->update(['section_id' => $schedule->section_id]);

        $this->get(route('student-evaluation.login'))->assertOk()->assertSee('Student number');
        $this->get(route('student-evaluation.show', $evaluation))->assertRedirect(route('student-evaluation.login'));
        $this->from(route('student-evaluation.login'))->post(route('student-evaluation.sign-in'), ['student_no' => 'UNKNOWN'])
            ->assertSessionHasErrors('student_no');
        $this->post(route('student-evaluation.sign-in'), ['student_no' => $student->student_no])
            ->assertRedirect(route('student-evaluation.index'));
        $this->assertGuest();
        $this->get(route('student-evaluation.index'))->assertOk()
            ->assertSee('Assigned class')->assertDontSee('Other class')->assertDontSee('Draft class')->assertDontSee('Closed class');
        $this->get(route('student-evaluation.show', $evaluation))->assertOk()->assertSee('Strongly Agree');
        $this->get(route('student-evaluation.show', $other))->assertNotFound();
        $this->post(route('student-evaluation.submit', $other), ['answers' => $this->answers($other)])->assertNotFound();

        $subject->update(['remark' => SubjectRemark::Dropped]);
        $this->get(route('student-evaluation.show', $evaluation))->assertNotFound();
        $this->post(route('student-evaluation.logout'))->assertRedirect(route('student-evaluation.login'));
        $this->get(route('student-evaluation.index'))->assertRedirect(route('student-evaluation.login'));
    }

    public function test_student_submits_once_and_hrd_sees_aggregated_scores_and_escaped_comments(): void
    {
        $schedule = $this->scheduledClass();
        $evaluation = $this->publish($schedule);
        $student = Student::factory()->create();
        $otherStudent = Student::factory()->create();
        $this->enroll($student, $schedule);
        $this->enroll($otherStudent, $schedule);
        $this->post(route('student-evaluation.sign-in'), ['student_no' => $student->student_no]);

        $url = route('student-evaluation.submit', $evaluation);
        $form = route('student-evaluation.show', $evaluation);
        $this->from($form)->post($url, ['answers' => [266 => 8]])->assertSessionHasErrors('answers.266');
        $this->assertDatabaseCount('faculty_evaluation_responses', 0);

        $answers = $this->answers($evaluation, 5);
        $answers[316] = '<b>Provides clear instructions</b>';
        $this->post($url, ['answers' => $answers, 'student_id' => $otherStudent->id])
            ->assertRedirect(route('student-evaluation.index'))->assertSessionHas('status', 'Your evaluation was submitted.');
        $this->post($url, ['answers' => $this->answers($evaluation, 1)])
            ->assertSessionHas('status', 'You already submitted this evaluation.');
        $this->assertDatabaseHas('faculty_evaluation_responses', ['student_id' => $student->id]);
        $this->assertDatabaseCount('faculty_evaluation_responses', 1);
        $this->get(route('student-evaluation.index'))->assertOk()->assertSee('Submitted')->assertDontSee('Provides clear instructions');

        $this->post(route('student-evaluation.sign-in'), ['student_no' => $otherStudent->student_no]);
        $this->post($url, ['answers' => $this->answers($evaluation, 3)])->assertRedirect(route('student-evaluation.index'));
        $this->actingAs($this->userWithRole('hr_officer'));
        $this->get(route('faculty-evaluation.results', $evaluation))->assertOk()
            ->assertSee('4.00 / 5')->assertSee('<b>Provides clear instructions</b>')
            ->assertDontSee($student->full_name)->assertDontSee($otherStudent->full_name);
    }

    private function scheduledClass(?Subject $subject = null, ?Section $section = null): ClassSchedule
    {
        $subject ??= Subject::query()->create(['code' => 'EVAL 01', 'name' => 'Faculty Evaluation Test', 'department' => Department::College, 'units' => 3]);
        $section ??= $this->section($this->level('COL1'), 'COL 1-A');

        return ClassSchedule::query()->create([
            'term_id' => $this->firstSem->id,
            'section_id' => $section->id,
            'subject_id' => $subject->id,
            'instructor_id' => Employee::factory()->create()->id,
            'days' => ['M', 'W'],
            'time_from' => '08:00',
            'time_to' => '09:00',
        ]);
    }

    private function enroll(Student $student, ClassSchedule $schedule): Enrollment
    {
        $enrollment = $student->enrollments()->create([
            'term_id' => $schedule->term_id,
            'section_id' => $schedule->section_id,
            'grade_level_id' => $schedule->section->grade_level_id,
            'status' => EnrollmentStatus::Enrolled,
            'enrolled_at' => now(),
        ]);
        $enrollment->subjects()->create(['subject_id' => $schedule->subject_id]);

        return $enrollment;
    }

    private function publish(ClassSchedule $schedule, array $overrides = []): FacultyEvaluation
    {
        return app(FacultyEvaluationService::class)->create($this->evaluationData($schedule, $overrides));
    }

    private function evaluationData(ClassSchedule $schedule, array $overrides = []): array
    {
        return [
            'term_id' => $schedule->term_id,
            'class_schedule_id' => $schedule->id,
            'title' => 'Faculty performance',
            'opens_on' => today()->toDateString(),
            'closes_on' => today()->addDays(5)->toDateString(),
            'is_published' => true,
            ...$overrides,
        ];
    }

    private function answers(FacultyEvaluation $evaluation, int $rating = 5): array
    {
        $answers = [];
        foreach ($evaluation->questionnaire()['groups'] as $group) {
            foreach ($group['questions'] as $id => $question) {
                $answers[$id] = $question['type'] === 'rating' ? $rating : 'Feedback for this class.';
            }
        }

        return $answers;
    }
}
