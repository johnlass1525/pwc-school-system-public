<?php

namespace App\Modules\Accounting\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounting\Filament\Pages\Assessment as AssessmentPage;
use App\Modules\Accounting\Filament\Pages\DailyCashCollection;
use App\Modules\Accounting\Filament\Pages\StudentLedger;
use App\Modules\Accounting\Enums\LineKind;
use App\Modules\Accounting\Enums\PaymentStatus;
use App\Modules\Accounting\Models\Assessment;
use App\Modules\Accounting\Models\FeeAdjustment;
use App\Modules\Accounting\Models\Payment;
use App\Modules\Accounting\Models\PaymentLine;
use App\Modules\Accounting\Services\AssessmentService;
use App\Modules\Accounting\Services\LedgerService;
use App\Modules\Accounting\Services\PaymentService;
use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Registrar\Services\ChangeOfSubjectsService;
use App\Modules\Registrar\Services\DocumentService;
use App\Modules\Students\Models\Student;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/** Fees & Assessment printouts: assessment, official receipt, statement of account, collection report. */
class FeesDocumentController extends Controller
{
    public function __construct(private DocumentService $documents) {}

    public function assessment(Enrollment $enrollment): Response
    {
        abort_unless(AssessmentPage::canAccess(), 403);
        $assessment = Assessment::query()->with(['lines', 'installments', 'scheme', 'assessor'])->where('enrollment_id', $enrollment->id)->firstOrFail();
        $enrollment->load(['student', 'term', 'gradeLevel', 'program', 'curriculum', 'section']);
        $account = app(LedgerService::class)->account($enrollment);
        $subjects = app(AssessmentService::class)->subjectRows($enrollment);

        $adjustments = FeeAdjustment::query()->where('enrollment_id', $enrollment->id)->get();
        $payments = PaymentLine::query()->with('payment')->where('enrollment_id', $enrollment->id)
            ->where('kind', '!=', LineKind::Other->value)
            ->whereHas('payment', fn ($q) => $q->where('status', PaymentStatus::Valid))
            ->get()->sortBy(fn ($l) => [$l->payment->paid_on, $l->id]);

        return $this->pdf('accounting::pdf.assessment', [
            'enrollment' => $enrollment,
            'assessment' => $assessment,
            'subjects' => $subjects,
            'account' => $account,
            'discounts' => round((float) $assessment->discount + $adjustments->filter(fn ($a) => $a->type->isCredit())->sum('amount'), 2),
            'charges' => round((float) $adjustments->reject(fn ($a) => $a->type->isCredit())->sum('amount'), 2),
            'firstPayment' => $payments->first(),
            'schedule' => app(AssessmentService::class)->remainingSchedule($assessment->scheme, $account['balance']),
            'studentType' => Enrollment::query()->where('student_id', $enrollment->student_id)->where('term_id', '<', $enrollment->term_id)->exists()
                ? 'Old' : str_replace(' student', '', $enrollment->student->entry_status?->getLabel() ?? 'New'),
        ])->stream(Str::slug("certificate-of-registration-{$enrollment->student->student_no}-{$enrollment->term->name}").'.pdf');
    }

    public function receipt(Payment $payment): Response
    {
        abort_unless((bool) auth()->user()?->can('fees.collect'), 403);
        $payment->load(['student', 'lines.enrollment.term', 'receiver', 'canceller']);

        return $this->pdf('accounting::pdf.receipt', ['payment' => $payment], 'a5', 'landscape')
            ->stream(Str::slug("or-{$payment->or_no}").'.pdf');
    }

    public function statement(Student $student): Response
    {
        abort_unless(StudentLedger::canAccess(), 403);
        $ledger = app(LedgerService::class);
        $accounts = $ledger->accounts($student);
        $balance = 0.0;
        $entries = [];
        foreach ($accounts as $a) {
            $entries[$a['enrollment']->id] = $ledger->entries($a['enrollment'], $balance);
            $balance = $entries[$a['enrollment']->id] ? end($entries[$a['enrollment']->id])['balance'] : $balance;
        }

        return $this->pdf('accounting::pdf.statement', [
            'student' => $student,
            'accounts' => $accounts,
            'entries' => $entries,
        ])->stream(Str::slug("ledger-{$student->student_no}").'.pdf');
    }

    public function collection(): Response
    {
        abort_unless(DailyCashCollection::canAccess(), 403);
        $from = request()->date('from')?->toDateString() ?? today()->toDateString();
        $to = request()->date('to')?->toDateString() ?? $from;
        $cashier = request()->integer('cashier') ?: null;

        return $this->pdf('accounting::pdf.collection', [
            ...app(PaymentService::class)->collection($from, $to, $cashier),
            'from' => $from,
            'to' => $to,
            'cashierName' => $cashier ? \App\Models\User::query()->whereKey($cashier)->value('name') : null,
        ], orientation: 'landscape')->stream("collection-{$from}-{$to}.pdf");
    }

    /** @param  array<string, mixed>  $data */
    private function pdf(string $view, array $data, ?string $paper = null, string $orientation = 'portrait'): \Barryvdh\DomPDF\PDF
    {
        return Pdf::loadView($view, [...$data, 'school' => $this->documents->school()])
            ->setOption('isFontSubsettingEnabled', true)
            ->setPaper($paper ?? config('school.paper', 'letter'), $orientation);
    }
}
