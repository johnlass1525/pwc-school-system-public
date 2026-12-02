<?php

/*
| Curriculum building defaults (Registrar setup → Curricula / Subjects).
*/

return [

    // Contact hours per unit for the semester, used to pre-fill hours when units are entered.
    // (e.g. 3 lecture units = 54 hours; 1 lab unit = 18 hours)
    'hours_per_lec_unit' => 18,
    'hours_per_lab_unit' => 18,

    // Senior High / College block-section enrollment must name the section, so class schedules and rooms
    // apply (Assessment / Certification of Registration). Off in phpunit.xml except where tested.
    'block_requires_section' => env('REGISTRAR_BLOCK_REQUIRES_SECTION', true),

    // Senior High / College enrollment and Add subjects offer only subjects with a class schedule this semester
    // (a section offers them on Class programs). Off in phpunit.xml except where tested.
    'subjects_require_schedule' => env('REGISTRAR_SUBJECTS_REQUIRE_SCHEDULE', true),

    // Suggestions for a subject's group; any other text can be typed.
    'subject_groups' => [
        'Basic ITE Core Courses',
        'Professional Courses',
        'General Education Courses',
        'GE Electives',
        'Institutional and Institutional Professional Requirements',
        'Mandated Courses',
        'Major Courses',
        'Electives',
        'PE',
        'NSTP',
        'Practicum / OJT',
    ],
];
