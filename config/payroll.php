<?php

/*
 * Default payroll rates (Philippines), used until a table is saved on Payroll Setup (payroll_rates) and for dates before
 * its first version. Change rates on that page, not here; see
 * docs/modules/payroll.md. Amounts in pesos.
 */
return [
    // Semi-monthly: 1st cut-off 1st-15th, paid the 15th; 2nd cut-off 16th-end of month, paid the last day.
    'first_cutoff_end' => 15,

    // Daily rate of a monthly-paid employee = monthly x 12 / this; per hour = daily / hours_per_day.
    'working_days_per_year' => 261,
    'hours_per_day' => 8,

    // Government contributions are computed on the month's pay and deducted on the 'second' cut-off, or half on each ('split').
    'contributions_on' => 'second',

    // No contributions when the month's compensation is below this (the lowest SSS bracket), e.g. a part-timer with a
    // few hours; their contributions would exceed their pay.
    'contributions_min_compensation' => 4750,

    // 13th month pay and other benefits are tax-exempt up to this a year (TRAIN); the excess is taxable.
    'thirteenth_month_exempt' => 90000,

    // Consultants' 13th month pay has no exemption: this flat rate of the whole amount is withheld (10%).
    'consultant_thirteenth_month_tax' => 0.10,

    // Overtime (approved entries, for employees with overtime pay on): hours x hourly rate x this (125%).
    'overtime_rate' => 1.25,

    // Loan cap (Payroll Setup > Loan cap): a new loan is allowed only if net pay a month after all deductions stays at
    // least this part of the monthly salary.
    'loans' => ['enabled' => true, 'min_net_rate' => 0.30],

    // SSS (2025): monthly salary credit in 500 steps.
    'sss' => [
        'msc_min' => 5000,
        'msc_max' => 35000,
        'msc_step' => 500,
        'ee_rate' => 0.05,
        'er_rate' => 0.10,
        'ec_low' => 10,   // employer's EC when the MSC is below ec_threshold
        'ec_high' => 30,
        'ec_threshold' => 15000,
    ],

    // PhilHealth (2025): premium on the month's basic salary, shared equally.
    'philhealth' => [
        'rate' => 0.05,
        'floor' => 10000,
        'ceiling' => 100000,
    ],

    // Pag-IBIG (HDMF, 2024): on pay up to the maximum fund salary.
    'pagibig' => [
        'max_salary' => 10000,
        'ee_rate' => 0.02,
        'ee_rate_low' => 0.01,
        'low_threshold' => 1500,
        'er_rate' => 0.02,
    ],

    // PERAA retirement plan (www.peraa.org, Employees' Trust): premiums on the basic monthly salary of members
    // (employees with a PERAA no. in HR). The school's share is at least 4%; the employee's share is optional.
    // Deducted with the government contributions (2nd cut-off, or half on each).
    'peraa' => [
        'enabled' => true,
        'er_rate' => 0.04,
        'ee_rate' => 0.0,
        // Deduct the employee's share before computing withholding tax (only if the school's plan qualifies).
        'ee_tax_exempt' => false,
    ],

    // BIR withholding tax on compensation, semi-monthly (TRAIN, 2023 onwards): [over, base tax, rate on the excess].
    'tax_semi_monthly' => [
        [0, 0, 0],
        [10417, 0, 0.15],
        [16667, 937.50, 0.20],
        [33333, 4270.70, 0.25],
        [83333, 16770.70, 0.30],
        [333333, 91770.70, 0.35],
    ],
];
