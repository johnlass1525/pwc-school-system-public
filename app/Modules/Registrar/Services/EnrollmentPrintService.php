<?php

namespace App\Modules\Registrar\Services;

use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Printouts of Enrollment > Reports and Statistics: the page hands over what it shows (as filtered), kept for the
 * user for 30 minutes under a token; the PDF route renders it. Either a table (columns, rows, group titles) or one
 * of the statistics / summary views with its data.
 *
 * Payload: title, subtitle, and either columns + rows (rows: ['group' => ?string, 'cells' => string[]])
 * or view + data.
 */
class EnrollmentPrintService
{
    private const TTL_MINUTES = 30;

    public function __construct(private DocumentService $documents) {}

    /** @param  array<string, mixed>  $payload */
    public function remember(array $payload): string
    {
        $token = (string) Str::uuid();
        Cache::put("enrollment-print:{$token}", [...$payload, 'user_id' => auth()->id()], now()->addMinutes(self::TTL_MINUTES));

        return $token;
    }

    /** The printout for the user who asked for it, or null when it expired or is someone else's. */
    public function pdf(string $token): ?DomPdf
    {
        $payload = Cache::get("enrollment-print:{$token}");
        if (! is_array($payload) || ($payload['user_id'] ?? null) !== auth()->id()) {
            return null;
        }

        $wide = count($payload['columns'] ?? []) > 6 || ($payload['landscape'] ?? false);

        return Pdf::loadView('registrar::pdf.enrollment-report', [...$payload, 'school' => $this->documents->school()])
            ->setOption('isFontSubsettingEnabled', true)
            ->setPaper(config('school.paper', 'letter'), $wide ? 'landscape' : 'portrait');
    }

    /** "students-not-enrolled-2026-12-03.pdf" */
    public static function filename(string $title): string
    {
        return Str::slug($title).'-'.now()->format('Y-m-d').'.pdf';
    }
}
