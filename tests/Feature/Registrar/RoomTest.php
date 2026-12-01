<?php

namespace Tests\Feature\Registrar;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\RoomType;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Filament\Resources\Rooms\Pages\ManageRooms;
use App\Modules\Registrar\Filament\Resources\Rooms\RoomResource;
use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Models\Room;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Services\ClassScheduleService;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

class RoomTest extends RegistrarTestCase
{
    public function test_rooms_are_created_with_location_type_and_capacity(): void
    {
        $this->actingAs($this->userWithRole('registrar'));

        Livewire::test(ManageRooms::class)
            ->callAction('create', [
                'building' => 'Bagobo Building', 'floor' => 'Ground', 'code' => 'BG 102',
                'name' => 'SHS Computer Laboratory', 'type' => RoomType::ComputerLaboratory->value,
                'last_inspected_on' => '2026-11-20', 'remarks' => 'All PCs working',
                'for_subject_assignment' => true, 'check_conflict' => true,
                'capacity_regular' => 40, 'capacity_irregular' => 5,
            ])
            ->assertHasNoActionErrors();

        $room = Room::query()->sole();
        $this->assertSame(['Bagobo Building', 'Ground', RoomType::ComputerLaboratory, 45], [$room->building, $room->floor, $room->type, $room->capacity]);
        $this->assertSame('BG 102 · Bagobo Building, Ground (SHS Computer Laboratory)', $room->label);

        // Same room # is fine in another building, not in the same one.
        Livewire::test(ManageRooms::class)
            ->callAction('create', ['building' => 'Bagobo', 'code' => 'BG 102', 'type' => 'classroom'])
            ->assertHasNoActionErrors();
        Livewire::test(ManageRooms::class)
            ->callAction('create', ['building' => 'Bagobo Building', 'code' => 'BG 102', 'type' => 'classroom'])
            ->assertHasActionErrors(['code' => 'unique']);

        // Total can't be below regular + irregular.
        Livewire::test(ManageRooms::class)
            ->callAction('create', ['building' => 'Mansaka', 'code' => 'AVR', 'type' => 'lecture_room', 'capacity_regular' => 50, 'capacity' => 45])
            ->assertHasActionErrors(['capacity']);

        $this->get(RoomResource::getUrl('index'))->assertOk()
            ->assertSee('Location')->assertSee('Capacity (no. of students)')->assertSee('For subject assignment')->assertSee('Check room conflict');
    }

    public function test_room_flags_control_class_schedules(): void
    {
        $bsit = $this->program('BSIT', Department::College);
        $this->curriculum($this->level('COL1'), TermType::FirstSemester, ['ITCC 001', 'GECC 001'], $bsit);
        $a = $this->section($this->level('COL1'), 'BSIT 1-A', $bsit);
        $b = $this->section($this->level('COL1'), 'BSIT 1-B', $bsit);
        $office = Room::query()->create(['building' => 'Bagobo', 'code' => 'BG 104', 'type' => 'office', 'for_subject_assignment' => false]);
        $court = Room::query()->create(['building' => 'Main', 'code' => 'COURT', 'type' => 'gymnasium', 'check_conflict' => false]);
        $slot = fn (array $o) => [
            'term_id' => $this->firstSem->id, 'subject_id' => Subject::query()->where('code', 'ITCC 001')->value('id'),
            'component' => 'lec', 'days' => ['M'], 'time_from' => '07:30', 'time_to' => '08:30', 'offering_type' => 'regular', ...$o,
        ];

        try {
            app(ClassScheduleService::class)->save($slot(['section_id' => $a->id, 'room_id' => $office->id]));
            $this->fail('Office should not be assignable');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('room_id', $e->errors());
        }

        // A room with "check room conflict" off can hold two classes at once.
        app(ClassScheduleService::class)->save($slot(['section_id' => $a->id, 'room_id' => $court->id]));
        app(ClassScheduleService::class)->save($slot(['section_id' => $b->id, 'room_id' => $court->id]));
        $this->assertSame(2, ClassSchedule::query()->where('room_id', $court->id)->count());
    }
}
