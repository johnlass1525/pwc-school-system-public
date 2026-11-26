<?php

/*
| School details printed on report cards, transcripts and certificates.
| Set these in .env. Put the school logo at public/images/school-logo.png
| (it is left out of documents until the file exists).
*/

return [
    // Official school name for printouts (the app itself is still called APP_NAME).
    'name' => env('SCHOOL_NAME', env('APP_NAME', 'PWC School System')),
    'address' => env('SCHOOL_ADDRESS', ''),
    'contact' => env('SCHOOL_CONTACT', ''),
    'deped_school_id' => env('SCHOOL_DEPED_ID', ''),
    'registrar_name' => env('SCHOOL_REGISTRAR', ''),
    'principal_name' => env('SCHOOL_PRINCIPAL', ''),
    'logo_path' => public_path('images/school-logo.png'),
    // Paper for printed documents: letter (short bond), legal (long bond) or a4.
    'paper' => env('SCHOOL_PAPER', 'letter'),
];
