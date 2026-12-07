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
| These are only the defaults: each school year has its own grading setup (periods with
| weights, passing grade, college conversion table), edited on Registrar setup > School
| Years > Grading. A school year without one uses the previous school year's.
|
| Final grade = weighted average of the periods. Percentage finals are rounded to a whole
| number; college percentages are rounded, then converted with "conversion"; point grades
| entered directly are rounded to the nearest step in "points_scale", and anything worse
| than the passing grade becomes 5.00. See docs/modules/registrar.md.
*/

$quarters = ['q1' => '1st Quarter', 'q2' => '2nd Quarter', 'q3' => '3rd Quarter', 'q4' => '4th Quarter'];

return [

    'departments' => [
        'preschool' => ['scale' => 'percentage', 'periods' => $quarters, 'passing' => 75],
        'elementary' => ['scale' => 'percentage', 'periods' => $quarters, 'passing' => 75],
        'junior_high' => ['scale' => 'percentage', 'periods' => $quarters, 'passing' => 75],
        // Senior High enrolls for the full year; each subject runs one semester of two quarters.
        'senior_high' => ['scale' => 'percentage', 'periods' => ['q1' => '1st Quarter', 'q2' => '2nd Quarter'], 'passing' => 75],
        // College: instructors enter percentages, converted to 1.00-5.00 with "conversion" below ("points" = enter the grade).
        'college' => ['scale' => 'points', 'periods' => ['prelim' => 'Prelim', 'midterm' => 'Midterm', 'final' => 'Final'], 'passing' => 3.00, 'entry' => 'percentage'],
    ],

    // College conversion of the final percentage (rounded to a whole number): from percentage => grade. Below the
    // lowest row is 5.00 (failed). These are the defaults of a new setup; each school year keeps its own
    // (Registrar setup > School Years > Grading).
    'conversion' => [
        97 => 1.00,
        94 => 1.25,
        91 => 1.50,
        88 => 1.75,
        85 => 2.00,
        82 => 2.25,
        79 => 2.50,
        76 => 2.75,
        75 => 3.00,
    ],

    // Lowest grade that may be recorded on the percentage scale (DepEd floor).
    'percentage_min' => 60,

    'points_scale' => [1.00, 1.25, 1.50, 1.75, 2.00, 2.25, 2.50, 2.75, 3.00, 5.00],

    // Grades > Convert INC to Failed Grade: an INC not completed this many months after its term ended becomes a
    // failing grade (5.00, or the lowest percentage).
    'inc_deadline_months' => (int) env('GRADING_INC_DEADLINE_MONTHS', 12),

    // DepEd descriptors for the report card.
    'descriptors' => [
        90 => 'Outstanding',
        85 => 'Very Satisfactory',
        80 => 'Satisfactory',
        75 => 'Fairly Satisfactory',
        0 => 'Did Not Meet Expectations',
    ],

    // Academic honors on the report card (DepEd Order No. 36, s. 2016): general average from => honor, for the
    // departments listed, when no subject is failed. College honors (Dean's list, Latin honors) follow the school's
    // own rules and are not set here yet.
    'honors' => [
        98 => 'With Highest Honors',
        95 => 'With High Honors',
        90 => 'With Honors',
    ],
    'honors_departments' => ['elementary', 'junior_high', 'senior_high'],
];
