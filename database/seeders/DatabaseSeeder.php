<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Students\Models\Guardian;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Services\StudentNumberService;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([RolesAndPermissionsSeeder::class, GradeLevelSeeder::class, HrSeeder::class]);

        // Demo data for local development only. Change this password after first login.
        if (app()->environment('local')) {
            $admin = User::query()->firstOrCreate(
                ['username' => 'admin'],
                ['name' => 'System Administrator', 'email' => 'admin@pwc.test', 'password' => 'password'],
            );
            $admin->assignRole('super_admin');

            if (Student::query()->doesntExist()) {
                $numbers = app(StudentNumberService::class);

                Student::factory(25)
                    ->state(fn () => ['student_no' => $numbers->next()])
                    ->create()
                    ->each(fn (Student $student) => $student->guardians()->attach(
                        Guardian::factory()->create(),
                        ['relationship' => 'mother', 'is_primary' => true],
                    ));
            }

            $this->call([RegistrarDemoSeeder::class, HrDemoSeeder::class]);
        }
    }
}
