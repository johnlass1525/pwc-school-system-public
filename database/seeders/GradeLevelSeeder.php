<?php

namespace Database\Seeders;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Models\GradeLevel;
use Illuminate\Database\Seeder;

/** Nursery to College 4th year. Safe to re-run. */
class GradeLevelSeeder extends Seeder
{
    public function run(): void
    {
        $levels = [
            ['NUR', 'Nursery', Department::Preschool],
            ['K', 'Kinder', Department::Preschool],
        ];

        foreach (range(1, 12) as $g) {
            $department = match (true) {
                $g <= 6 => Department::Elementary,
                $g <= 10 => Department::JuniorHigh,
                default => Department::SeniorHigh,
            };
            $levels[] = ["G{$g}", "Grade {$g}", $department];
        }

        // 5th year is for evening-class curricula.
        foreach (['1st', '2nd', '3rd', '4th', '5th'] as $i => $year) {
            $levels[] = ['COL'.($i + 1), "{$year} Year College", Department::College];
        }

        foreach ($levels as $order => [$code, $name, $department]) {
            GradeLevel::query()->updateOrCreate(
                ['code' => $code],
                ['name' => $name, 'department' => $department, 'sort_order' => ($order + 1) * 10],
            );
        }
    }
}
