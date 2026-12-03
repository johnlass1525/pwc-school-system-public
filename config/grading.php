<?php

/*
|--------------------------------------------------------------------------
| Grading rules per department
|--------------------------------------------------------------------------
|
| scale:   "percentage" (DepEd style, 60-100) or "points" (college 1.00-5.00, lower is better)
| periods: grading periods encoded per subject, in order (key => label)
| passing: lowest passing percentage, or highest passing point grade
|
| Final grade = average of all periods. Percentage finals are rounded to a whole
| number; point finals are rounded to the nearest step in "points_scale", and anything
| worse than the passing grade becomes 5.00.
|
| Change these to match the school's grading policy. See docs/modules/registrar.md.
*/

$quarters = ['q1' => '1st Quarter', 'q2' => '2nd Quarter', 'q3' => '3rd Quarter', 'q4' => '4th Quarter'];

return [

    'departments' => [
        'preschool' => ['scale' => 'percentage', 'periods' => $quarters, 'passing' => 75],
        'elementary' => ['scale' => 'percentage', 'periods' => $quarters, 'passing' => 75],
        'junior_high' => ['scale' => 'percentage', 'periods' => $quarters, 'passing' => 75],
        // Senior High enrolls for the full year; each subject runs one semester of two quarters.
        'senior_high' => ['scale' => 'percentage', 'periods' => ['q1' => '1st Quarter', 'q2' => '2nd Quarter'], 'passing' => 75],
        'college' => ['scale' => 'points', 'periods' => ['prelim' => 'Prelim', 'midterm' => 'Midterm', 'final' => 'Final'], 'passing' => 3.00],
    ],

    // Lowest grade that may be recorded on the percentage scale (DepEd floor).
    'percentage_min' => 60,

    'points_scale' => [1.00, 1.25, 1.50, 1.75, 2.00, 2.25, 2.50, 2.75, 3.00, 5.00],

    // DepEd descriptors for the report card.
    'descriptors' => [
        90 => 'Outstanding',
        85 => 'Very Satisfactory',
        80 => 'Satisfactory',
        75 => 'Fairly Satisfactory',
        0 => 'Did Not Meet Expectations',
    ],
];
