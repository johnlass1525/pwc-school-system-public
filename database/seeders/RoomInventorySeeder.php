<?php

namespace Database\Seeders;

use App\Modules\Registrar\Enums\RoomType;
use App\Modules\Registrar\Models\Room;
use Illuminate\Database\Seeder;

/**
 * Rooms copied from the school's old room list (screenshot, Nov 2026).
 * "Check room conflict" was ✘ or blank for every room there; it is turned on for every room used
 * for subject assignment so two classes can't be booked in one room at the same time.
 * Safe to re-run: matches on building + room #.
 *
 * php artisan db:seed --class=RoomInventorySeeder
 */
class RoomInventorySeeder extends Seeder
{
    /** building, floor, room #, description, type, for subject assignment, total capacity, regular capacity */
    private const ROOMS = [
        ['MANDAYA BUILDING', '2nd', '200', null, RoomType::Classroom, true, 45, null],
        ['MANSAKA', '4th', 'AVR', null, RoomType::LectureRoom, true, 45, null],
        ['BAGOBO BUILDING', '1st', 'BG 101', null, RoomType::Library, true, 300, null],
        ['BAGOBO BUILDING', '1st', 'BG 102', 'BED CEPT LABORATORY', RoomType::Laboratory, false, null, null],
        ['BAGOBO', 'Ground', 'BG 102', 'SHS COMPUTER LABORATORY', RoomType::LectureRoom, true, 45, 45],
        ['BAGOBO', 'Basement 1', 'BG 102-1ST', null, RoomType::ComputerLaboratory, true, 45, 45],
        ['BAGOBO', 'Ground', 'BG 102-2ND', 'SHS COMPUTER LABORATORY', RoomType::LectureRoom, true, 45, 45],
        ['BAGOBO BUILDING', '1st', 'BG 103', 'ELEMENTARY COMPUTER LABORATORY', RoomType::ComputerLaboratory, false, null, null],
        ['BAGOBO', 'Ground', 'BG 103-1ST', null, RoomType::ComputerLaboratory, false, null, null],
        ['BAGOBO', 'Ground', 'BG 103-2ND', null, RoomType::ComputerLaboratory, false, null, null],
        ['BAGOBO BUILDING', '1st', 'BG 104', 'PTA/ ATHLETICS OFFICE', RoomType::Office, false, null, null],
        ['BAGOBO BUILDING', '1st', 'BG 105', 'MUSIC ROOM', RoomType::Room, false, null, null],
        ['BAGOBO BUILDING', '1st', 'BG 106', null, RoomType::Room, true, null, null],
        ['BAGOBO BUILDING', '1st', 'BG 107', null, RoomType::Classroom, true, 300, null],
        ['BAGOBO BUILDING', '1st', 'BG 108', null, RoomType::Office, true, 150, null],
    ];

    public function run(): void
    {
        foreach (self::ROOMS as [$building, $floor, $code, $description, $type, $assignable, $total, $regular]) {
            $room = Room::withTrashed()->updateOrCreate(
                ['building' => $building, 'code' => $code],
                [
                    'floor' => $floor,
                    'name' => $description,
                    'type' => $type,
                    'for_subject_assignment' => $assignable,
                    'check_conflict' => $assignable,
                    'capacity_regular' => $regular,
                    'capacity' => $total,
                    'is_active' => true,
                ],
            );
            if ($room->trashed()) {
                $room->restore();
            }
        }
    }
}
