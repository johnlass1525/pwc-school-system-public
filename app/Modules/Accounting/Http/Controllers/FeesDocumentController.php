<?php

namespace App\Modules\Accounting\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Accounting\Enums\FeeCategory;
use App\Modules\Accounting\Enums\LineKind;
use App\Modules\Accounting\Enums\PaymentStatus;
use App\Modules\Accounting\Filament\Pages\Assessment as AssessmentPage;
use App\Modules\Accounting\Filament\Pages\DailyCashCollection;
use App\Modules\Accounting\Filament\Pages\StudentLedger;
use App\Modules\Accounting\Filament\Resources\Fees\FeeResource;
use App\Modules\Accounting\Models\Assessment;
use App\Modules\Accounting\Models\Fee;
use App\Modules\Accounting\Models\FeeAdjustment;
use App\Modules\Accounting\Models\Payment;
use App\Modules\Accounting\Models\PaymentLine;
use App\Modules\Accounting\Services\AssessmentService;
use App\Modules\Accounting\Services\LedgerService;
use App\Modules\Accounting\Services\PaymentService;
use App\Modules\Accounting\Services\TuitionListService;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\SchoolYear;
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
            'cashierName' => $cashier ? User::query()->whereKey($cashier)->value('name') : null,
        ], orientation: 'landscape')->stream("collection-{$from}-{$to}.pdf");
    }

    /** List of fees of a course (or the "All courses" default list), by category and year level, as in the old system. */
    public function feeList(): Response
    {
        abort_unless(FeeResource::canAccess(), 403);
        $year = SchoolYear::query()->findOrFail(request()->integer('school_year') ?: FeeResource::currentSchoolYearId());
        $course = (string) request()->query('course', FeeResource::DEFAULT_LIST);
        $program = $course !== FeeResource::DEFAULT_LIST ? Program::query()->findOrFail((int) $course) : null;
        $category = FeeCategory::tryFrom((string) request()->query('category'));
        $scope = in_array($scope = request()->query('scope'), [FeeResource::COLLEGE, FeeResource::BASIC_EDUCATION], true) ? $scope : null;

        $groups = Fee::query()->with(['subject', 'gradeLevel'])
            ->where('school_year_id', $year->id)
            ->where('is_active', true)
            ->when($program, fn ($q) => $q->where('program_id', $program->id), fn ($q) => FeeResource::applyScope($q->whereNull('program_id'), $scope))
            ->when($category, fn ($q) => $q->where('category', $category))
            ->orderByRaw('grade_level_id is not null')->orderBy('grade_level_id')->orderBy('name')
            ->get()
            ->sortBy(fn (Fee $fee) => array_search($fee->category, FeeCategory::cases(), true))
            ->groupBy(fn (Fee $fee) => $fee->category->value)
            ->map(fn ($fees) => $fees->groupBy(fn (Fee $fee) => mb_strtoupper($fee->gradeLevel?->name ?? 'All year')));

        return $this->pdf('accounting::pdf.fee-list', [
            'year' => $year,
            'course' => $program ? mb_strtoupper($program->name) : 'ALL COURSES (DEFAULT LIST)'.($scope ? ' - '.mb_strtoupper(FeeResource::scopeLabel($scope)) : ''),
            'groups' => $groups,
        ], orientation: 'landscape')->stream(Str::slug('fees-'.$year->name.'-'.($program?->code ?? 'all-courses')).'.pdf');
    }

    /** College tuition list as the old "List of tuition fee": courses with their own tuition, regular / evening / all. */
    public function tuitionList(TuitionListService $tuition): Response
    {
        abort_unless(FeeResource::canAccess(), 403);
        $year = SchoolYear::query()->findOrFail(request()->integer('school_year') ?: FeeResource::currentSchoolYearId());
        $schedule = in_array($s = request()->query('schedule'), ['regular', 'evening'], true) ? $s : null;

        return $this->pdf('accounting::pdf.tuition-list', [
            'year' => $year,
            'rows' => $tuition->rows($year, $schedule)->reject(fn ($row) => $row['default'])->values(),
            'years' => TuitionListService::YEARS,
            'scheduleLabel' => $schedule ? mb_strtoupper($schedule) : null,
        ], orientation: 'landscape')->stream(Str::slug('tuition-list-'.$year->name.($schedule ? '-'.$schedule : '')).'.pdf');
    }

    /** @param  array<string, mixed>  $data */
    private function pdf(string $view, array $data, ?string $paper = null, string $orientation = 'portrait'): \Barryvdh\DomPDF\PDF
    {
        return Pdf::loadView($view, [...$data, 'school' => $this->documents->school()])
            ->setOption('isFontSubsettingEnabled', true)
            ->setPaper($paper ?? config('school.paper', 'letter'), $orientation);
    }
}
