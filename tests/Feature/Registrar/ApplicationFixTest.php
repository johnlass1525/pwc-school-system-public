<?php

namespace Tests\Feature\Registrar;

use App\Models\User;
use App\Modules\Accounts\Enums\ApplicationFixScreen;
use App\Modules\Accounts\Filament\Pages\ApplicationFix;
use App\Modules\HR\Models\Employee;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\SubjectTerm;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Models\Room;
use App\Modules\Registrar\Models\SchoolYear;
use App\Modules\Registrar\Models\Section;
use App\Modules\Registrar\Models\Subject;
use Livewire\Livewire;

class ApplicationFixTest extends RegistrarTestCase
{
    public function test_missing_room_check_lists_unassigned_and_archived_rooms_in_the_selected_term(): void
    {
        $this->actingAs($this->userWithRole('super_admin'));
        $section = $this->section($this->level('COL1'));
        $room = $this->room('R1');
        $archived = $this->room('R2');
        $unassigned = $this->schedule($section, 'TBA 101');
        $archivedMeeting = $this->schedule($section, 'ROOM 102', ['room_id' => $archived->id]);
        $assigned = $this->schedule($section, 'ROOM 103', ['room_id' => $room->id]);
        $archived->delete();
        $olderYear = SchoolYear::query()->create(['name' => '2025-2026', 'starts_on' => '2025-06-16', 'ends_on' => '2026-04-30']);
        $olderTerm = $olderYear->terms()->create(['type' => TermType::FirstSemester]);
        $older = $this->schedule($section, 'OLDER 101', ['term_id' => $olderTerm->id]);

        Livewire::withQueryParams(['screen' => ApplicationFixScreen::MissingRoom->value])->test(ApplicationFix::class)
            ->assertCanSeeTableRecords([$unassigned, $archivedMeeting])
            ->assertCanNotSeeTableRecords([$assigned, $older])
            ->assertSee(['No room assigned (TBA)', 'Assigned room is archived'])
            ->set('data.term_id_year', $olderYear->name)
            ->assertCanSeeTableRecords([$older])
            ->assertCanNotSeeTableRecords([$unassigned, $archivedMeeting]);
        $this->assertSame($archived->id, $archivedMeeting->fresh()->room_id);
    }

    public function test_class_program_check_flags_invalid_entries_duplicates_and_conflicts(): void
    {
        $this->actingAs($this->userWithRole('super_admin'));
        $section = $this->section($this->level('COL1'));
        $otherSection = $this->section($this->level('COL1'), 'B');
        $instructor = Employee::factory()->create();
        $invalid = $this->schedule($section, 'INVALID', ['days' => [], 'time_to' => '07:30']);
        $original = $this->schedule($section, 'DUPLICATE', ['instructor_id' => $instructor->id]);
        $duplicate = $this->schedule($section, 'DUPLICATE', ['time_from' => '11:00', 'time_to' => '12:00']);
        $sectionClash = $this->schedule($section, 'SECTION CLASH');
        $instructorClash = $this->schedule($otherSection, 'INSTRUCTOR CLASH', ['instructor_id' => $instructor->id]);
        $adjacent = $this->schedule($section, 'ADJACENT', ['time_from' => '09:00', 'time_to' => '10:00']);
        $lab = $this->schedule($section, 'DUPLICATE', ['component' => 'lab', 'time_from' => '13:00', 'time_to' => '14:00']);

        Livewire::withQueryParams(['screen' => ApplicationFixScreen::ClassProgram->value])->test(ApplicationFix::class)
            ->assertCanSeeTableRecords([$invalid, $original, $duplicate, $sectionClash, $instructorClash])
            ->assertCanNotSeeTableRecords([$adjacent, $lab])
            ->assertSee([
                'Meeting days are missing or invalid', 'Meeting time is missing or invalid',
                'Duplicate schedule for the section, subject and component', 'Section time conflict', 'Instructor time conflict',
            ]);
        $this->assertDatabaseCount('class_schedules', 7);
    }

    public function test_room_assignment_check_respects_conflict_settings_and_separate_college_terms(): void
    {
        $this->actingAs($this->userWithRole('super_admin'));
        $section = $this->section($this->level('COL1'));
        $otherSection = $this->section($this->level('COL1'), 'B');
        $room = $this->room('REGULAR');
        $shared = $this->room('SHARED', ['check_conflict' => false]);
        $unavailable = $this->room('INACTIVE', ['is_active' => false]);
        $first = $this->schedule($section, 'FIRST', ['room_id' => $room->id, 'subject_term' => SubjectTerm::First]);
        $second = $this->schedule($otherSection, 'SECOND', ['room_id' => $room->id, 'subject_term' => SubjectTerm::Second]);
        $clash = $this->schedule($otherSection, 'CLASH', ['room_id' => $room->id, 'subject_term' => SubjectTerm::First]);
        $sharedFirst = $this->schedule($section, 'SHARED 1', ['room_id' => $shared->id]);
        $sharedSecond = $this->schedule($otherSection, 'SHARED 2', ['room_id' => $shared->id]);
        $inactiveRoom = $this->schedule($section, 'INACTIVE', ['room_id' => $unavailable->id]);
        $noRoom = $this->schedule($section, 'TBA');

        Livewire::withQueryParams(['screen' => ApplicationFixScreen::RoomAssignment->value])->test(ApplicationFix::class)
            ->assertCanSeeTableRecords([$first, $clash, $inactiveRoom])
            ->assertCanNotSeeTableRecords([$second, $sharedFirst, $sharedSecond, $noRoom])
            ->assertSee(['Room time conflict', 'Room is unavailable for class assignments']);
        $this->assertSame($room->id, $clash->fresh()->room_id);
    }

    public function test_a_delegated_check_is_visible_without_granting_the_other_checks(): void
    {
        $staff = User::factory()->create()->givePermissionTo('registrar.view');
        $this->actingAs($staff);
        $allowed = ApplicationFix::getUrl(['screen' => ApplicationFixScreen::MissingRoom->value]);
        $other = ApplicationFix::getUrl(['screen' => ApplicationFixScreen::RoomAssignment->value]);
        $this->get($allowed)->assertForbidden();

        $staff->givePermissionTo('page.'.ApplicationFixScreen::MissingRoom->permissionKey());
        $this->get($allowed)->assertOk()->assertSee(['Application Fix', 'Room Info Not Found'])
            ->assertDontSee(['Check Room Assignment Error', 'Open room assignments']);
        $this->get($other)->assertForbidden();
        $this->get(ApplicationFix::getUrl(['screen' => 'update-back-account']))->assertNotFound();
    }

    /** @param  array<string, mixed>  $attributes */
    private function schedule(Section $section, string $code, array $attributes = []): ClassSchedule
    {
        $subject = Subject::query()->firstOrCreate(['code' => $code], ['name' => $code, 'department' => Department::College, 'units' => 3]);

        return ClassSchedule::query()->create(array_replace([
            'term_id' => $this->firstSem->id, 'section_id' => $section->id, 'subject_id' => $subject->id,
            'days' => ['M'], 'time_from' => '08:00', 'time_to' => '09:00',
        ], $attributes));
    }

    /** @param  array<string, mixed>  $attributes */
    private function room(string $code, array $attributes = []): Room
    {
        return Room::query()->create(array_replace(['code' => $code, 'for_subject_assignment' => true, 'check_conflict' => true], $attributes));
    }
}
