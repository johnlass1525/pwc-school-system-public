<?php

namespace App\Modules\Registrar\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Registrar\Services\EnrollmentPrintService;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

/** PDF of an Enrollment > Reports or Statistics page, as the user had it filtered (see EnrollmentPrintService). */
class EnrollmentReportController extends Controller
{
    public function show(string $token, EnrollmentPrintService $prints): Response
    {
        $pdf = $prints->pdf($token);
        abort_if($pdf === null, 404, 'This printout has expired. Press Print again on the page.');

        return $pdf->stream(EnrollmentPrintService::filename((string) (Cache::get("enrollment-print:{$token}")['title'] ?? 'report')));
    }
}
