<?php

use App\Modules\Registrar\Http\Controllers\DocumentController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/admin');

// Printable PDFs (opened from buttons in the admin panel).
Route::middleware('auth')->prefix('admin/documents')->name('documents.')->group(function () {
    Route::get('report-card/{enrollment}', [DocumentController::class, 'reportCard'])->name('report-card');
    Route::get('report-cards/{section}/{term}', [DocumentController::class, 'sectionReportCards'])->name('section-report-cards');
    Route::get('issued/{issuance}', [DocumentController::class, 'issuance'])->name('issuance');
    Route::get('checklist/{student}', [DocumentController::class, 'checklist'])->name('checklist');
    Route::get('prospectus/{curriculum}', [DocumentController::class, 'prospectus'])->name('prospectus');
});
