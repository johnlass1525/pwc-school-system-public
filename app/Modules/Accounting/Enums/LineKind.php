<?php

namespace App\Modules\Accounting\Enums;

/** What part of an OR pays for. */
enum LineKind: string
{
    /** Paid for a term before (or upon) enrollment; linked to the enrollment once enrolled. */
    case Downpayment = 'downpayment';

    /** Paid on an enrolled term's account (tuition and fees, back accounts). */
    case Account = 'account';

    /** Non-tuition item (transcript, ID, uniform...). Charged and paid at once; no effect on the balance. */
    case Other = 'other';

    /** Counts against the term account's balance. */
    public function onAccount(): bool
    {
        return $this !== self::Other;
    }
}
