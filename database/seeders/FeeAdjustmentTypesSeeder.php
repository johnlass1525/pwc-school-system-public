<?php

namespace Database\Seeders;

use App\Modules\Accounting\Enums\AdjustmentType;
use App\Modules\Accounting\Enums\DiscountBasis;
use App\Modules\Accounting\Models\EducationalAssistance;
use Illuminate\Database\Seeder;

/**
 * Fee adjustment types from the old system's "List of Fee Adjustment for 1st Sem, 2026 - 2027" (page 1 of 3).
 * Names with "Scholarship" are scholarships, the rest discounts. Safe to re-run (matched by name).
 */
class FeeAdjustmentTypesSeeder extends Seeder
{
    /** name => [percent or ['php' => amount], discount on, all semesters] */
    public const TYPES = [
        "10% Spec'l 60th Anniversary Year" => [10, 'tuition', false],
        '100% Personnel Tuition Privilege' => [100, 'tuition', false],
        "100% Salin'Lahi (Tuition + Misc)" => [100, 'tuition_misc', true],
        '15% (Tuition)- Athletes Discount' => [15, 'tuition', true],
        '25% Athletes Discount ( TF+Misc)' => [25, 'tuition_misc', true],
        '25% Athletes Discount (tuition)' => [25, 'tuition', true],
        '30% Athletes Discount' => [30, 'tuition', false],
        '35% Special 60th Anniversary Yea' => [35, 'tuition', false],
        '50% Athletes Discount' => [50, 'tuition_misc_other', false],
        '50% Athletes Discount- Weekend' => [50, 'tuition_misc', false],
        '50% Personnel Tuition Privilege' => [50, 'tuition', false],
        '50% Special Promo Discount' => [50, 'tuition', false],
        "50%(Salin'Lahi) Tuition + Misc" => [50, 'tuition_misc', true],
        "50%(Salin'Lahi) Tuition Fee Only" => [50, 'tuition', true],
        '50%(TF Only)Athletes Discount' => [50, 'tuition', true],
        'Academic Scholarship- 100% Misc.' => [100, 'misc', true],
        'Academic Scholarship-10% Tuition' => [10, 'tuition', false],
        'Academic Scholarship-15% Tuition' => [15, 'tuition', false],
        'Academic Scholarship-20% Tuition' => [20, 'tuition', false],
        'Academic Scholarship-25% Tuition' => [25, 'tuition', false],
        'Academic Scholarship-50% Tuition' => [50, 'tuition', true],
        'Academic Scholarship-75% Tuition' => [75, 'tuition', false],
        'Alumni Discount' => [5, 'tuition', false],
        'Ciudades Scholarship' => [['php' => 20000], 'tuition', false],
        'Early Bird Discount' => [['php' => 250], 'tuition', false],
        'Family discount - 100%' => [100, 'tuition', false],
        'Family Discount - 30%' => [30, 'tuition', false],
        'Family Discount - 40%' => [40, 'tuition', false],
        'Family Discount- 5 %' => [5, 'tuition', true],
        'Family discount- 5% TF only' => [5, 'tuition', false],
    ];

    public function run(): void
    {
        foreach (self::TYPES as $name => [$discount, $basis, $allSemesters]) {
            EducationalAssistance::query()->updateOrCreate(['name' => $name], [
                'type' => str_contains(mb_strtolower($name), 'scholarship') ? AdjustmentType::Scholarship : AdjustmentType::Discount,
                'percent' => is_array($discount) ? null : $discount,
                'fixed_amount' => is_array($discount) ? $discount['php'] : null,
                'basis' => DiscountBasis::from($basis),
                'all_semesters' => $allSemesters,
                'is_active' => true,
            ]);
        }
    }
}
