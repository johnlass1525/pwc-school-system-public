<?php

use App\Modules\Accounting\Http\Controllers\FeesDocumentController;
use App\Modules\Registrar\Http\Controllers\DocumentController;
use App\Modules\Registrar\Http\Controllers\EnrollmentReportController;
use App\Modules\Registrar\Http\Controllers\FinalGradeSheetController;
use App\Modules\Registrar\Http\Controllers\SchoolFormController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/admin');

// Printable PDFs (opened from buttons in the admin panel).
Route::middleware('auth')->prefix('admin/documents')->name('documents.')->group(function () {
    Route::get('report-card/{enrollment}', [DocumentController::class, 'reportCard'])->name('report-card');
    Route::get('report-cards/{section}/{term}', [DocumentController::class, 'sectionReportCards'])->name('section-report-cards');
    Route::get('issued/{issuance}', [DocumentController::class, 'issuance'])->name('issuance');
    Route::get('checklist/{student}', [DocumentController::class, 'checklist'])->name('checklist');
    Route::get('prospectus/{curriculum}', [DocumentController::class, 'prospectus'])->name('prospectus');
    Route::get('faculty-load/{employee}', [DocumentController::class, 'facultyLoad'])->name('faculty-load');
    Route::get('enrollment-report/{token}', [EnrollmentReportController::class, 'show'])->whereUuid('token')->name('enrollment-report');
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
});
