<?php

/*
|--------------------------------------------------------------------------
| DepEd school forms (SF1, SF9, SF10)
|--------------------------------------------------------------------------
|
| Region, division and district printed in the headers of the school forms. The school name and
| DepEd school ID come from config/school.php (SCHOOL_NAME, SCHOOL_DEPED_ID).
*/

return [
    'region' => env('SCHOOL_REGION', 'XI'),
    'division' => env('SCHOOL_DIVISION', 'Davao City'),
    'district' => env('SCHOOL_DISTRICT', ''),

    // DepEd Order No. 8, s. 2015: core values and behavior statements on SF9 (marked AO / SO / RO / NO per quarter).
    'core_values' => [
        '1. Maka-Diyos' => [
            "Expresses one's spiritual beliefs while respecting the spiritual beliefs of others",
            'Shows adherence to ethical principles by upholding truth',
        ],
        '2. Makatao' => [
            'Is sensitive to individual, social, and cultural differences',
            'Demonstrates contributions toward solidarity',
        ],
        '3. Maka-kalikasan' => [
            'Cares for the environment and utilizes resources wisely, judiciously, and economically',
        ],
        '4. Makabansa' => [
            'Demonstrates pride in being a Filipino; exercises the rights and responsibilities of a Filipino citizen',
            'Demonstrates appropriate behavior in carrying out activities in the school, community, and country',
        ],
    ],

    'marking' => [
        'AO' => 'Always Observed',
        'SO' => 'Sometimes Observed',
        'RO' => 'Rarely Observed',
        'NO' => 'Not Observed',
    ],

    // SF9 / SF10 grading scale (DepEd Order No. 8, s. 2015).
    'descriptors' => [
        ['Outstanding', '90-100', 'Passed'],
        ['Very Satisfactory', '85-89', 'Passed'],
        ['Satisfactory', '80-84', 'Passed'],
        ['Fairly Satisfactory', '75-79', 'Passed'],
        ['Did Not Meet Expectations', 'Below 75', 'Failed'],
    ],

    // SF1 REMARKS column codes.
    'sf1_indicators' => [
        'T/O' => 'Transferred Out',
        'T/I' => 'Transferred In',
        'DRP' => 'Dropped',
        'LE' => 'Late Enrollment',
        'CCT' => 'CCT Recipient',
        'B/A' => 'Balik-Aral',
        'LWD' => 'Learner With Disability',
        'ACL' => 'Accelerated',
    ],
];
