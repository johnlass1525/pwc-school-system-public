<?php

use App\Modules\Accounting\Http\Controllers\BooksDocumentController;
use App\Modules\Accounting\Http\Controllers\CollectionDocumentController;
use App\Modules\Accounting\Http\Controllers\FeesDocumentController;
use App\Modules\Accounting\Http\Controllers\ReceivablesDocumentController;
use App\Modules\Accounts\Http\Controllers\LoginActivityPrintController;
use App\Modules\Faculty\Http\Controllers\GradeSheetController;
use App\Modules\HR\Http\Controllers\BiometricKioskController;
use App\Modules\HR\Http\Controllers\DtrDocumentController;
use App\Modules\HR\Http\Controllers\EmployeeDocumentController;
use App\Modules\HR\Http\Controllers\FacultyEvaluationReportController;
use App\Modules\HR\Http\Controllers\HrReportController;
use App\Modules\HR\Http\Controllers\SecurityMaintenance201Controller;
use App\Modules\HR\Http\Controllers\SecurityMaintenanceDtrController;
use App\Modules\HR\Http\Controllers\StudentEvaluationController;
use App\Modules\Payroll\Http\Controllers\PayrollDocumentController;
use App\Modules\Payroll\Http\Controllers\SupplyReportController;
use App\Modules\Procurement\Http\Controllers\CanvassingDocumentController;
use App\Modules\Procurement\Http\Controllers\PurchaseOrderDocumentController;
use App\Modules\Procurement\Http\Controllers\QuotationAttachmentController;
use App\Modules\Registrar\Http\Controllers\DocumentController;
use App\Modules\Registrar\Http\Controllers\EnrollmentReportController;
use App\Modules\Registrar\Http\Controllers\FinalGradeSheetController;
use App\Modules\Registrar\Http\Controllers\SchoolFormController;
use App\Modules\Students\Enums\StudentPortalPage;
use App\Modules\Students\Http\Controllers\ParentPortalController;
use App\Modules\Students\Http\Controllers\StudentPortalController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/admin');

Route::get('faculty/documents/grade-sheet/{classSchedule}', GradeSheetController::class)->whereNumber('classSchedule')
    ->middleware(['auth:faculty,web', 'cache.headers:private;no_store'])->name('faculty.documents.grade-sheet');

Route::prefix('biometric-kiosk')->name('biometric-kiosk.')
    ->middleware('cache.headers:private;no_store')->controller(BiometricKioskController::class)->group(function () {
        Route::get('/', 'show')->name('show');
        Route::post('/', 'punch')->middleware('throttle:20,1')->name('punch');
    });

Route::prefix('student/evaluation')->name('student-evaluation.')
    ->middleware('cache.headers:private;no_store')->controller(StudentEvaluationController::class)->group(function () {
        Route::get('login', 'login')->name('login');
        Route::post('login', 'signIn')->middleware('throttle:15,1')->name('sign-in');
        Route::post('logout', 'logout')->name('logout');
        Route::get('/', 'index')->name('index');
        Route::get('{evaluation}', 'show')->whereNumber('evaluation')->name('show');
        Route::post('{evaluation}', 'submit')->whereNumber('evaluation')->name('submit');
    });

Route::prefix('student')->name('student-portal.')
    ->middleware(['panel:student', 'cache.headers:private;no_store'])->controller(StudentPortalController::class)->group(function () {
        Route::get('login', 'login')->name('login');
        Route::post('login', 'authenticate')->middleware('throttle:10,1,student-parent-login')->name('authenticate');
        Route::get('setup', 'setup')->name('setup');
        Route::get('setup/link/{student}/{token}', 'verifySetupLink')->whereNumber('student')->where('token', '[A-Za-z0-9]{32}')
            ->middleware('throttle:20,1,student-portal-setup-link')->name('setup-link');
        Route::post('setup', 'completeSetup')->middleware('throttle:10,1,student-portal-setup')->name('complete-setup');

        Route::middleware(['auth:student', 'auth.session'])->group(function () {
            Route::get('/', 'show')->name('home');
            Route::post('logout', 'logout')->name('logout');
            Route::get('{screen}', 'show')->whereIn('screen', array_column(StudentPortalPage::cases(), 'value'))->name('page');
        });
    });

Route::prefix('parent')->name('parent-portal.')
    ->middleware(['panel:parent', 'cache.headers:private;no_store'])->controller(ParentPortalController::class)->group(function () {
        Route::get('login', 'login')->name('login');
        Route::post('login', 'authenticate')->middleware('throttle:10,1,student-parent-login')->name('authenticate');
        Route::get('setup', 'setup')->name('setup');
        Route::post('setup', 'completeSetup')->middleware('throttle:10,1,parent-portal-setup')->name('complete-setup');

        Route::middleware(['auth:parent', 'auth.session'])->group(function () {
            Route::get('/', 'show')->name('home');
            Route::post('logout', 'logout')->name('logout');
            Route::get('{screen}', 'show')->whereIn('screen', array_column(StudentPortalPage::cases(), 'value'))->name('page');
        });
    });

Route::get('admin/faculty-evaluations/{evaluation}/results', [FacultyEvaluationReportController::class, 'show'])
    ->middleware(['auth', 'cache.headers:private;no_store'])->withTrashed()->name('faculty-evaluation.results');

// Printable PDFs (opened from buttons in the admin panel).
Route::middleware('auth')->prefix('admin/documents')->name('documents.')->group(function () {
    Route::get('report-card/{enrollment}', [DocumentController::class, 'reportCard'])->name('report-card');
    Route::get('report-cards/{section}/{term}', [DocumentController::class, 'sectionReportCards'])->name('section-report-cards');
    Route::get('issued/{issuance}', [DocumentController::class, 'issuance'])->name('issuance');
    Route::get('checklist/{student}', [DocumentController::class, 'checklist'])->name('checklist');
    Route::get('residency-status/{student}', [DocumentController::class, 'residencyStatus'])->name('residency-status');
    Route::get('prospectus/{curriculum}', [DocumentController::class, 'prospectus'])->name('prospectus');
    Route::get('faculty-load/{employee}', [DocumentController::class, 'facultyLoad'])->name('faculty-load');
    Route::get('subject-list', [DocumentController::class, 'subjectList'])->name('subject-list');
    Route::get('enrollment-report/{token}', [EnrollmentReportController::class, 'show'])->whereUuid('token')->name('enrollment-report');
    Route::get('employee-201/{employee}', [EmployeeDocumentController::class, 'show'])->withTrashed()->name('employee-201');
    Route::get('employee-201-batch', [EmployeeDocumentController::class, 'batch'])->name('employee-201-batch');
    Route::get('security-maintenance-201/{person}', SecurityMaintenance201Controller::class)->withTrashed()->name('security-maintenance-201');
    Route::get('security-maintenance-dtr', SecurityMaintenanceDtrController::class)->name('security-maintenance-dtr');
    Route::get('security-maintenance-approved-overtime', [SecurityMaintenanceDtrController::class, 'approvedOvertime'])->name('security-maintenance-approved-overtime');
    Route::get('dtr/{employee}', [DtrDocumentController::class, 'show'])->withTrashed()->name('dtr');
    Route::get('dtr-print', [DtrDocumentController::class, 'print'])->middleware('signed')->name('dtr-print');
    Route::get('holidays/{year}', [HrReportController::class, 'holidays'])->where('year', '[0-9]{4}')->name('holidays');
    Route::get('hr-reports/{report}', [HrReportController::class, 'show'])->name('hr-report');
    Route::get('edtr-reports/{report}', [HrReportController::class, 'edtr'])->name('edtr-report');
    Route::get('login-activity/{account}', LoginActivityPrintController::class)->whereNumber('account')->name('login-activity');
    Route::get('supply-reports/{report}', SupplyReportController::class)->name('supply-report');
    Route::get('supply-reports/{report}/excel', [SupplyReportController::class, 'excel'])->name('supply-report-excel');
    // DepEd school forms (Nursery to Grade 12).
    Route::get('sf1/{section}/{term}', [SchoolFormController::class, 'sf1'])->name('sf1');
    Route::get('sf9/{enrollment}', [SchoolFormController::class, 'sf9'])->name('sf9');
    Route::get('sf9/section/{section}/{term}', [SchoolFormController::class, 'sectionSf9'])->name('section-sf9');
    Route::get('sf10/{student}/{level}', [SchoolFormController::class, 'sf10'])->whereIn('level', ['es', 'jhs', 'shs'])->name('sf10');
    Route::get('final-grade-sheet/{term}/{section}/{subject}', [FinalGradeSheetController::class, 'finalReport'])->name('final-grade-sheet');
});

// Fees & Assessment printouts.
Route::middleware('auth')->prefix('admin/fees-documents')->name('fees-documents.')->group(function () {
    Route::get('assessment/{enrollment}', [FeesDocumentController::class, 'assessment'])->name('assessment');
    Route::get('receipt/{payment}', [FeesDocumentController::class, 'receipt'])->name('receipt');
    Route::get('statement/{student}', [FeesDocumentController::class, 'statement'])->name('statement');
    Route::get('collection', [FeesDocumentController::class, 'collection'])->name('collection');
    Route::get('fee-list', [FeesDocumentController::class, 'feeList'])->name('fee-list');
    Route::get('tuition-list', [FeesDocumentController::class, 'tuitionList'])->name('tuition-list');
});

// Accounting menu printouts (books of accounts).
Route::middleware('auth')->prefix('admin/books-documents')->name('books-documents.')->group(function () {
    Route::get('chart-of-accounts', [BooksDocumentController::class, 'chart'])->name('chart');
    Route::get('journal', [BooksDocumentController::class, 'journal'])->name('journal');
    Route::get('journal/{entry}', [BooksDocumentController::class, 'voucher'])->name('voucher');
    Route::get('general-ledger', [BooksDocumentController::class, 'ledger'])->name('ledger');
    Route::get('trial-balance', [BooksDocumentController::class, 'trialBalance'])->name('trial-balance');
    Route::get('income-statement', [BooksDocumentController::class, 'incomeStatement'])->name('income-statement');
    Route::get('balance-sheet', [BooksDocumentController::class, 'balanceSheet'])->name('balance-sheet');
});

// Payroll printouts (Payroll > Payroll Runs, Remittance Reports, Loan Balances, Pay History).
Route::middleware('auth')->prefix('admin/payroll-documents')->name('payroll-documents.')->controller(PayrollDocumentController::class)->group(function () {
    Route::get('payslip/{line}', 'payslip')->name('payslip');
    Route::get('runs/{run}/payslips', 'payslips')->name('payslips');
    Route::get('runs/{run}/register', 'register')->name('register');
    Route::get('runs/{run}/bank-file', 'bankFile')->name('bank-file');
    Route::get('remittance', 'remittance')->name('remittance');
    Route::get('loans', 'loans')->name('loans');
    Route::get('pay-history', 'payHistory')->name('pay-history');
    Route::get('pay-history/excel', 'payHistoryExcel')->name('pay-history-excel');
    Route::get('thirteenth-month', 'thirteenthMonth')->name('thirteenth-month');
    Route::get('thirteenth-month/excel', 'thirteenthMonthExcel')->name('thirteenth-month-excel');
});

Route::get('admin/procurement/orders/{order}/print', PurchaseOrderDocumentController::class)->whereNumber('order')
    ->middleware(['auth', 'cache.headers:private;no_store'])->name('procurement.orders.print');
Route::get('admin/procurement/canvassing/{requisition}/print', CanvassingDocumentController::class)->whereNumber('requisition')
    ->middleware(['auth', 'cache.headers:private;no_store'])->name('procurement.canvassing.print');
Route::get('admin/procurement/quotations/{quotation}/attachment', QuotationAttachmentController::class)->whereNumber('quotation')
    ->middleware('auth:web')->name('procurement.quotations.attachment');
Route::get('faculty/procurement/quotations/{quotation}/attachment', QuotationAttachmentController::class)->whereNumber('quotation')
    ->middleware('auth:faculty')->name('faculty.procurement.quotations.attachment');

// Collections printouts (Fees & Assessment > Collections).
Route::middleware('auth')->prefix('admin/collection-documents')->name('collection-documents.')->group(function () {
    Route::get('summary', [CollectionDocumentController::class, 'summary'])->name('summary');
    Route::get('fee-types', [CollectionDocumentController::class, 'feeTypes'])->name('fee-types');
    Route::get('or-register', [CollectionDocumentController::class, 'register'])->name('register');
    Route::get('discounts', [CollectionDocumentController::class, 'discounts'])->name('discounts');
});

// Receivables printouts (Fees & Assessment > Receivables).
Route::middleware('auth')->prefix('admin/receivables-documents')->name('receivables-documents.')->group(function () {
    Route::get('summary', [ReceivablesDocumentController::class, 'summary'])->name('summary');
    Route::get('balances', [ReceivablesDocumentController::class, 'balances'])->name('balances');
    Route::get('statements', [ReceivablesDocumentController::class, 'statements'])->name('statements');
    Route::get('statement/{enrollment}', [ReceivablesDocumentController::class, 'statement'])->name('statement');
    Route::get('promissory-notes', [ReceivablesDocumentController::class, 'promissoryNotes'])->name('promissory-notes');
});
