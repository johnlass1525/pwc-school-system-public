<?php

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Enums\LineKind;
use App\Modules\Accounting\Enums\PaymentStatus;
use App\Modules\Accounting\Enums\PromissoryStatus;
use App\Modules\Accounting\Models\PaymentLine;
use App\Modules\Accounting\Models\PaymentScheme;
use App\Modules\Accounting\Models\PromissoryNote;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\Term;
use App\Modules\Students\Models\Student;

/**
 * Enrollment flow: before a student is enrolled for a term the cashier takes the downpayment,
 * or a promissory note (PN) is approved. See docs/modules/accounting.md.
 */
class EnrollmentClearanceService
{
    public function enabled(): bool
    {
        return (bool) config('fees.require_downpayment');
    }

    /** Smallest downpayment of the school year's active schemes (null = any amount). */
    public function requiredDownpayment(Term $term): ?float
    {
        $min = PaymentScheme::query()->where('school_year_id', $term->school_year_id)
            ->where('is_active', true)->where('downpayment', '>', 0)->min('downpayment');

        return $min !== null ? (float) $min : null;
    }

    public function downpaymentPaid(Student $student, Term $term): float
    {
        return round((float) PaymentLine::query()
            ->where('kind', LineKind::Downpayment->value)
            ->where('term_id', $term->id)
            ->whereHas('payment', fn ($q) => $q->where('student_id', $student->id)->where('status', PaymentStatus::Valid))
            ->sum('amount'), 2);
    }

    public function activeNote(Student $student, Term $term): ?PromissoryNote
    {
        return PromissoryNote::query()->where('student_id', $student->id)->where('term_id', $term->id)
            ->where('status', PromissoryStatus::Active)->latest('id')->first();
    }

    /** Why the student can't be enrolled yet, or null when cleared. */
    public function problem(Student $student, Term $term): ?string
    {
        if (! $this->enabled() || $this->activeNote($student, $term)) {
            return null;
        }

        $paid = $this->downpaymentPaid($student, $term);
        $required = $this->requiredDownpayment($term);

        if ($paid <= 0) {
            return "No downpayment or promissory note for {$term->name}. The cashier takes the downpayment"
                .($required ? ' (at least '.number_format($required, 2).')' : '').' on Fees & Assessment > Payment, or file a promissory note.';
        }
        if ($required !== null && $paid + 0.001 < $required) {
            return sprintf('The downpayment for %s is %s; at least %s is required (or file a promissory note).', $term->name, number_format($paid, 2), number_format($required, 2));
        }

        return null;
    }

    /** Status line for the enrollment form. */
    public function summary(Student $student, Term $term): string
    {
        if ($note = $this->activeNote($student, $term)) {
            return "Promissory note {$note->pn_no}: ".number_format((float) $note->amount, 2).' to be paid by '.$note->promised_on->format('M j, Y').'.';
        }
        $paid = $this->downpaymentPaid($student, $term);

        return $paid > 0 ? 'Downpayment paid: '.number_format($paid, 2).'.' : 'No downpayment or promissory note yet.';
    }

    /** Attach the term's downpayments to the new enrollment so they count on its account. */
    public function link(Enrollment $enrollment): void
    {
        PaymentLine::query()
            ->where('kind', LineKind::Downpayment->value)
            ->where('term_id', $enrollment->term_id)
            ->whereNull('enrollment_id')
            ->whereHas('payment', fn ($q) => $q->where('student_id', $enrollment->student_id))
            ->update(['enrollment_id' => $enrollment->id]);
    }
}
