<?php

return [
    // Enrollment needs a downpayment (at least the smallest scheme downpayment of the school year)
    // or an active promissory note for that term. Off in tests that don't exercise it (phpunit.xml).
    'require_downpayment' => env('FEES_REQUIRE_DOWNPAYMENT', true),
];
