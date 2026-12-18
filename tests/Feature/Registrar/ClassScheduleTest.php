<?php

namespace Tests\Feature\Registrar;

use App\Models\User;
use App\Modules\HR\Enums\EmploymentStatus;
use App\Modules\HR\Models\Employee;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\SubjectTerm;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Filament\Pages\ClassPrograms;
use App\Modules\Registrar\Filament\Resources\Enrollments\Pages\ViewEnrollment;
use App\Modules\Registrar\Filament\Resources\Enrollments\RelationManagers\SubjectsRelationManager;
use App\Modules\Registrar\Filament\Resources\Rooms\RoomResource;
use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Models\Room;
use App\Modules\Registrar\Models\Section;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Services\ClassScheduleService;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Students\Models\Student;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

class ClassScheduleTest extends RegistrarTestCase
{
    private function base(): array
    {
        $bsit = $this->program('BSIT', Department::College);
        $curriculum = $this->curriculum($this->level('COL1'), TermType::FirstSemester, ['ITCC 001', 'GECC 001'], $bsit);
        Subject::query()->where('code', 'ITCC 001')->update(['lec_units' => 2, 'lab_units' => 1]);
        $sectionA = $this->section($this->level('COL1'), 'BSIT 1-A', $bsit);
        $sectionB = $this->section($this->level('COL1'), 'BSIT 1-B', $bsit);
        $room = Room::query()->create(['building' => 'Mandaya Building', 'code' => '201', 'type' => 'classroom']);

        return [$bsit, $curriculum, $sectionA, $sectionB, $room];
    }

    private function slot(array $overrides = []): array
    {
        return [
            'term_id' => $this->firstSem->id,
            'subject_id' => Subject::query()->where('code', 'ITCC 001')->value('id'),
            'component' => 'lec',
            'days' => ['M', 'W', 'F'],
            'time_from' => '07:30',
            'time_to' => '08:30',
            'offering_type' => 'regular',
            ...$overrides,
        ];
    }

    private function rejects(array $data, string $field, string $contains): void
    {
        try {
            app(ClassScheduleService::class)->save($data);
            $this->fail("Expected a {$field} error");
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($field, $e->errors());
            $this->assertStringContainsString($contains, $e->errors()[$field][0]);
        }
    }

    public function test_schedule_is_saved_with_days_in_week_order_and_formatted(): void
    {
        [, , $a, , $room] = $this->base();

        $s = app(ClassScheduleService::class)->save($this->slot(['section_id' => $a->id, 'room_id' => $room->id, 'days' => ['F', 'm', 'W']]));

        $this->assertSame(['M', 'W', 'F'], $s->days);
        $this->assertSame('M-W-F 7:30 AM - 8:30 AM', $s->schedule_text);
    }

    public function test_a_section_has_one_schedule_per_subject_lecture_and_laboratory_together(): void
    {
        [, , $a, $b] = $this->base();
        $service = app(ClassScheduleService::class);
        $class = $service->save($this->slot(['section_id' => $a->id, 'days' => ['T', 'TH', 'SAT'], 'time_from' => '19:05', 'time_to' => '21:05']));

        // ITCC 001 (2/1 units) is one class: no separate Lab schedule, and no second schedule at another time.
        $this->rejects($this->slot(['section_id' => $a->id, 'component' => 'lab', 'days' => ['M'], 'time_from' => '13:00', 'time_to' => '16:00']), 'subject_id', 'already has a schedule in BSIT 1-A');
        $this->rejects($this->slot(['section_id' => $a->id, 'days' => ['W'], 'time_from' => '13:00', 'time_to' => '16:00']), 'subject_id', 'already has a schedule in BSIT 1-A');

        // Another section, and editing the same schedule, are fine.
        $service->save($this->slot(['section_id' => $b->id]));
        $class = $class->fresh();
        $service->save([...$class->only($class->getFillable()), 'days' => ['T', 'TH'], 'time_from' => '08:00', 'time_to' => '10:00'], $class);

        $this->assertSame(1, ClassSchedule::query()->where('section_id', $a->id)->count());
        $this->assertSame('T-TH 8:00 AM - 10:00 AM', $class->fresh()->schedule_text);
    }

    public function test_section_room_and_instructor_conflicts_are_rejected(): void
    {
        [, , $a, $b, $room] = $this->base();
        $teacher = Employee::factory()->create(['employment_status' => EmploymentStatus::Regular]);
        $gecc = Subject::query()->where('code', 'GECC 001')->value('id');
        app(ClassScheduleService::class)->save($this->slot(['section_id' => $a->id, 'room_id' => $room->id, 'instructor_id' => $teacher->id]));

        // Same section, overlapping Wednesday 8:00.
        $this->rejects($this->slot(['section_id' => $a->id, 'subject_id' => $gecc, 'days' => ['W'], 'time_from' => '08:00', 'time_to' => '09:00']), 'time_from', 'section already has a class');
        // Other section, same room.
        $this->rejects($this->slot(['section_id' => $b->id, 'room_id' => $room->id, 'days' => ['M']]), 'room_id', 'room is already used');
        // Other section, other room, same instructor.
        $this->rejects($this->slot(['section_id' => $b->id, 'instructor_id' => $teacher->id, 'days' => ['F']]), 'instructor_id', 'instructor already teaches');

        // No clash: back-to-back time, or different days.
        app(ClassScheduleService::class)->save($this->slot(['section_id' => $b->id, 'room_id' => $room->id, 'time_from' => '08:30', 'time_to' => '09:30']));
        app(ClassScheduleService::class)->save($this->slot(['section_id' => $b->id, 'subject_id' => $gecc, 'room_id' => $room->id, 'days' => ['T', 'TH']]));
        $this->assertSame(3, ClassSchedule::query()->count());
    }

    public function test_first_and_second_term_subjects_can_share_a_slot(): void
    {
        [, , $a] = $this->base();
        $gecc = Subject::query()->where('code', 'GECC 001')->value('id');

        app(ClassScheduleService::class)->save($this->slot(['section_id' => $a->id, 'subject_term' => SubjectTerm::First->value]));
        app(ClassScheduleService::class)->save($this->slot(['section_id' => $a->id, 'subject_id' => $gecc, 'subject_term' => SubjectTerm::Second->value]));

        $this->assertSame(2, ClassSchedule::query()->count());
    }

    public function test_time_and_days_are_validated(): void
    {
        [, , $a] = $this->base();

        $this->rejects($this->slot(['section_id' => $a->id, 'time_from' => '09:00', 'time_to' => '08:00']), 'time_to', 'later');
        $this->rejects($this->slot(['section_id' => $a->id, 'days' => []]), 'days', 'at least one day');
    }

    public function test_class_programs_page_creates_a_new_section_and_lists_schedules(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        [$bsit, $curriculum, , , $room] = $this->base();
        $itcc = Subject::query()->where('code', 'ITCC 001')->value('id');

        Livewire::test(ClassPrograms::class)
            ->fillForm([
                'level' => 'college', 'program_id' => $bsit->id, 'curriculum_id' => $curriculum->id, 'grade_level_id' => $this->level('COL1')->id,
                'term_id' => $this->firstSem->id, 'new_section' => 'BSIT 1-C',
                'subject_id' => $itcc, 'offering_type' => 'regular',
                'days' => ['T', 'TH'], 'time_from' => '13:00', 'time_to' => '16:00', 'room_id' => $room->id,
            ])
            ->call('add')
            ->assertHasNoFormErrors()
            ->assertNotified('Schedule added')
            ->assertSet('data.section_id', fn ($id) => Section::query()->where('name', 'BSIT 1-C')->value('id') === $id)
            ->assertCanSeeTableRecords(ClassSchedule::query()->get());

        $s = ClassSchedule::query()->sole();
        $this->assertSame(['T-TH 1:00 PM - 4:00 PM', 'BSIT 1-C'], [$s->schedule_text, $s->section->name]);
        $this->assertFalse(Livewire::test(ClassPrograms::class)->instance()->form->getComponent('component', withHidden: true) !== null, 'No Lec / Lab choice on the form.');
        $this->assertSame($curriculum->id, $s->curriculum_id);
    }

    public function test_page_shows_conflicts_on_the_fields(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        [$bsit, $curriculum, $a, , $room] = $this->base();
        app(ClassScheduleService::class)->save($this->slot(['section_id' => $a->id, 'room_id' => $room->id]));

        Livewire::test(ClassPrograms::class)
            ->fillForm([
                'level' => 'college', 'program_id' => $bsit->id, 'curriculum_id' => $curriculum->id, 'grade_level_id' => $this->level('COL1')->id,
                'term_id' => $this->firstSem->id, 'section_id' => $a->id,
                'subject_id' => Subject::query()->where('code', 'GECC 001')->value('id'), 'component' => 'lec', 'offering_type' => 'regular',
                'days' => ['M'], 'time_from' => '08:00', 'time_to' => '09:00',
            ])
            ->call('add')
            ->assertHasFormErrors(['time_from']);
    }

    public function test_schedule_appears_on_the_enrollment_and_access_rules(): void
    {
        [$bsit, $curriculum, $a, , $room] = $this->base();
        app(ClassScheduleService::class)->save($this->slot(['section_id' => $a->id, 'room_id' => $room->id]));
        $enrollment = app(EnrollmentService::class)->enroll(Student::factory()->create(['curriculum_id' => $curriculum->id]), $this->firstSem, $this->level('COL1'), $bsit, $a);

        $this->actingAs($this->userWithRole('registrar'));
        Livewire::test(SubjectsRelationManager::class, ['ownerRecord' => $enrollment, 'pageClass' => ViewEnrollment::class])
            ->assertSee('M-W-F 7:30 AM - 8:30 AM · 201')
            ->assertDontSee('Lec M-W-F');

        $this->get(ClassPrograms::getUrl())->assertOk();
        $this->get(RoomResource::getUrl('index'))->assertOk();

        $this->actingAs($this->teacherWithPages('registrar.class_programs'));
        $this->get(ClassPrograms::getUrl())->assertOk();
        Livewire::test(ClassPrograms::class)->call('add')->assertForbidden(); // teachers can view, not add

        $this->actingAs(User::factory()->create()->assignRole('hr_officer'));
        $this->get(ClassPrograms::getUrl())->assertForbidden();
    }
}
