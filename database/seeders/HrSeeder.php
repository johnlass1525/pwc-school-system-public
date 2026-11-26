<?php

namespace Database\Seeders;

use App\Modules\HR\Models\LeaveType;
use Illuminate\Database\Seeder;

/** Starter leave types from config/hr.php. Only adds codes that don't exist yet. */
class HrSeeder extends Seeder
{
    public function run(): void
    {
        foreach (config('hr.leave_types') as $type) {
            LeaveType::withTrashed()->firstOrCreate(['code' => $type['code']], $type);
        }
    }
}
