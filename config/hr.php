<?php

/*
| HR rules. Change these to match the school's policy; see docs/modules/hr.md.
*/

return [

    // Default work schedule used to compute late and undertime minutes.
    'schedule' => [
        'time_in' => env('HR_TIME_IN', '08:00'),
        'time_out' => env('HR_TIME_OUT', '17:00'),
        'grace_minutes' => (int) env('HR_GRACE_MINUTES', 0),
        // ISO weekdays that are working days (1 = Monday ... 7 = Sunday).
        'workdays' => [1, 2, 3, 4, 5],
    ],

    // Starter leave types (seeded once; edit them under HR setup → Leave types).
    // annual_credits null = no limit (e.g. leave without pay).
    'leave_types' => [
        ['code' => 'VL', 'name' => 'Vacation Leave', 'annual_credits' => 15, 'is_paid' => true],
        ['code' => 'SL', 'name' => 'Sick Leave', 'annual_credits' => 15, 'is_paid' => true],
        ['code' => 'ML', 'name' => 'Maternity Leave', 'annual_credits' => 105, 'is_paid' => true],
        ['code' => 'PL', 'name' => 'Paternity Leave', 'annual_credits' => 7, 'is_paid' => true],
        ['code' => 'SPL', 'name' => 'Solo Parent Leave', 'annual_credits' => 7, 'is_paid' => true],
        ['code' => 'LWOP', 'name' => 'Leave Without Pay', 'annual_credits' => null, 'is_paid' => false],
    ],
];
