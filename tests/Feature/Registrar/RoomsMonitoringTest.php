<?php

namespace Tests\Feature\Registrar;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Filament\Pages\RoomsMonitoring\RoomAssignments;
use App\Modules\Registrar\Filament\Pages\RoomsMonitoring\RoomListings;
use App\Modules\Registrar\Filament\Pages\RoomsMonitoring\RoomSchedule;
use App\Modules\Registrar\Filament\Resources\RoomReservations\Pages\ManageRoomReservations;
use App\Modules\Registrar\Filament\Resources\Rooms\Pages\ManageRooms;
use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Models\Room;
use App\Modules\Registrar\Models\RoomReservation;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Services\ClassScheduleService;
use App\Modules\Registrar\Services\RoomReservationService;
use Filament\Actions\Testing\TestAction;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

class RoomsMonitoringTest extends RegistrarTestCase
{
    private Room $room;

    private Room $other;

    private ClassSchedule $class;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->userWithRole('registrar'));
        $this->firstSem->update(['starts_on' => '2026-06-15', 'ends_on' => '2026-10-31']);

        $bsit = $this->program('BSIT', Department::College);
        $this->curriculum($this->level('COL1'), TermType::FirstSemester, ['ITCC 001', 'GECC 001'], $bsit);
        $section = $this->section($this->level('COL1'), 'BSIT 1-A', $bsit);
        $this->room = Room::query()->create(['code' => 'BG 101', 'building' => 'Bagobo Building', 'floor' => '1st', 'capacity' => 40,
            'is_active' => true, 'for_subject_assignment' => true, 'check_conflict' => true]);
        $this->other = Room::query()->create(['code' => 'BG 102', 'building' => 'Bagobo Building', 'floor' => '1st', 'capacity' => 40,
            'is_active' => true, 'for_subject_assignment' => true, 'check_conflict' => true]);
        $this->class = app(ClassScheduleService::class)->save([
            'term_id' => $this->firstSem->id, 'section_id' => $section->id, 'subject_id' => Subject::query()->where('code', 'ITCC 001')->value('id'),
            'days' => ['M', 'W'], 'time_from' => '08:00', 'time_to' => '09:30', 'offering_type' => 'regular', 'room_id' => $this->room->id,
        ]);
    }

    public function test_rooms_monitoring_pages_open(): void
    {
        foreach ([ManageRooms::class, RoomAssignments::class, RoomSchedule::class, RoomListings::class, ManageRoomReservations::class] as $page) {
            Livewire::test($page)->assertOk();
        }
        $this->get(RoomListings::getUrl())->assertOk()->assertSee('Rooms Monitoring');
    }

    public function test_assignments_set_the_room_of_a_class_without_double_booking(): void
    {
        $gecc = app(ClassScheduleService::class)->save([
            'term_id' => $this->firstSem->id, 'section_id' => $this->class->section_id, 'subject_id' => Subject::query()->where('code', 'GECC 001')->value('id'),
            'days' => ['M'], 'time_from' => '10:00', 'time_to' => '11:00', 'offering_type' => 'regular',
        ]);

        Livewire::test(RoomAssignments::class)
            ->assertCanSeeTableRecords([$this->class, $gecc])
            ->filterTable('has_room', false)
            ->assertCanSeeTableRecords([$gecc])->assertCanNotSeeTableRecords([$this->class])
            ->callAction(TestAction::make('assignRoom')->table($gecc), ['room_id' => $this->other->id])
            ->assertNotified('Room assigned');
        $this->assertSame($this->other->id, $gecc->fresh()->room_id);

        // Moving it to 8:00 in BG 101 would clash with ITCC 001 there.
        $gecc->update(['time_from' => '08:30', 'time_to' => '09:00']);
        Livewire::test(RoomAssignments::class)
            ->callAction(TestAction::make('assignRoom')->table($gecc), ['room_id' => $this->room->id])
            ->assertNotified('Room not assigned');
        $this->assertSame($this->other->id, $gecc->fresh()->room_id);
    }

    public function test_room_schedule_shows_the_week_and_upcoming_reservations(): void
    {
        RoomReservation::query()->create(['room_id' => $this->room->id, 'reserved_on' => today()->addDay(), 'time_from' => '13:00', 'time_to' => '15:00',
            'activity' => 'Faculty meeting', 'status' => RoomReservation::RESERVED]);

        Livewire::test(RoomSchedule::class)->assertSee('Choose a room')->assertActionHidden('print');
        Livewire::test(RoomSchedule::class, ['roomId' => $this->room->id])
            ->assertSeeInOrder(['Mon', '8:00 AM - 9:30 AM', 'ITCC 001', 'Tue', 'Wed', '8:00 AM - 9:30 AM'])
            ->assertSee(['Upcoming reservations', 'Faculty meeting'])
            ->assertActionVisible('print');
    }

    public function test_room_listings_count_the_classes_of_the_semester(): void
    {
        Livewire::test(RoomListings::class)
            ->assertCanSeeTableRecords([$this->room, $this->other])
            ->assertTableColumnStateSet('classes_count', 1, $this->room)
            ->assertTableColumnStateSet('classes_count', 0, $this->other);
    }

    public function test_reservations_are_refused_when_the_room_is_in_use(): void
    {
        $service = app(RoomReservationService::class);
        $monday = '2026-07-06'; // ITCC 001 meets in BG 101 on Mondays 8:00-9:30 this semester

        try {
            $service->save(['room_id' => $this->room->id, 'reserved_on' => $monday, 'time_from' => '09:00', 'time_to' => '10:00', 'activity' => 'Seminar']);
            $this->fail('Clash with a class was allowed');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('ITCC 001', $e->errors()['time_from'][0]);
        }

        $seminar = $service->save(['room_id' => $this->room->id, 'reserved_on' => $monday, 'time_from' => '09:30', 'time_to' => '11:00', 'activity' => 'Seminar']);
        $this->assertSame(auth()->id(), $seminar->reserved_by);
        $this->assertThrows(fn () => $service->save(['room_id' => $this->room->id, 'reserved_on' => $monday, 'time_from' => '10:00', 'time_to' => '12:00', 'activity' => 'Club meeting']),
            ValidationException::class);
        // Tuesday has no class; another room is free.
        $service->save(['room_id' => $this->room->id, 'reserved_on' => '2026-07-07', 'time_from' => '08:00', 'time_to' => '09:00', 'activity' => 'Orientation']);
        $service->save(['room_id' => $this->other->id, 'reserved_on' => $monday, 'time_from' => '10:00', 'time_to' => '12:00', 'activity' => 'Club meeting']);

        // Cancelled reservations free the room.
        $service->cancel($seminar);
        $service->save(['room_id' => $this->room->id, 'reserved_on' => $monday, 'time_from' => '10:00', 'time_to' => '12:00', 'activity' => 'Club meeting']);
        $this->assertSame(RoomReservation::CANCELLED, $seminar->fresh()->status);
    }

    public function test_semesters_without_dates_use_the_current_class_program(): void
    {
        $this->firstSem->update(['starts_on' => null, 'ends_on' => null]);

        $this->assertThrows(fn () => app(RoomReservationService::class)->save(['room_id' => $this->room->id, 'reserved_on' => '2026-07-06',
            'time_from' => '08:00', 'time_to' => '09:00', 'activity' => 'Seminar']), ValidationException::class);
    }

    public function test_reserve_room_page_creates_and_cancels_reservations(): void
    {
        $date = today()->addDays(3)->toDateString();
        Livewire::test(ManageRoomReservations::class)
            ->callAction('create', ['room_id' => $this->other->id, 'activity' => 'Parents orientation', 'reserved_on' => $date,
                'requested_by' => 'Guidance Office', 'time_from' => '13:00', 'time_to' => '15:00'])
            ->assertHasNoActionErrors();
        $reservation = RoomReservation::query()->where('activity', 'Parents orientation')->firstOrFail();
        $this->assertSame([$this->other->id, 'Guidance Office', RoomReservation::RESERVED], [$reservation->room_id, $reservation->requested_by, $reservation->status]);

        Livewire::test(ManageRoomReservations::class)
            ->assertCanSeeTableRecords([$reservation])
            ->callAction(TestAction::make('cancel')->table($reservation));
        $this->assertSame(RoomReservation::CANCELLED, $reservation->fresh()->status);
    }
}
