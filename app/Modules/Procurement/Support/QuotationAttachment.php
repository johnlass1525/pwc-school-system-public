<?php

namespace App\Modules\Procurement\Support;

use App\Modules\Procurement\Models\ProcurementQuotation;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class QuotationAttachment
{
    public const DIRECTORY = 'procurement/quotation-attachments';

    public const MAX_KILOBYTES = 10240;

    public const MIME_TYPES = [
        'pdf' => 'application/pdf',
        'jpg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
    ];

    public static function store(UploadedFile $file): string
    {
        $extension = array_search($file->getMimeType(), self::MIME_TYPES, true);
        if ($extension === false) {
            throw ValidationException::withMessages(['attachment' => 'Attach a PDF, JPG, PNG, or WebP file.']);
        }

        $path = $file->storeAs(self::DIRECTORY, Str::uuid().'.'.$extension, ['disk' => 'local', 'visibility' => 'private']);
        if ($path === false || ! Storage::disk('local')->exists($path)) {
            throw ValidationException::withMessages(['attachment' => 'The quotation file could not be stored.']);
        }

        return $path;
    }

    public static function url(ProcurementQuotation $quotation, bool $absolute = true): ?string
    {
        if (blank($quotation->attachment_path)) {
            return null;
        }

        $route = Filament::getCurrentPanel()?->getId() === 'faculty'
            ? 'faculty.procurement.quotations.attachment' : 'procurement.quotations.attachment';

        return route($route, $quotation, absolute: $absolute);
    }
}
