<?php

namespace App\Modules\Procurement\Http\Controllers;

use App\Models\User;
use App\Modules\Payroll\Filament\Pages\MySupplyRequests;
use App\Modules\Procurement\Enums\PurchaseApprovalStage;
use App\Modules\Procurement\Filament\Pages\Canvassing;
use App\Modules\Procurement\Models\ProcurementQuotation;
use App\Modules\Procurement\Services\PurchaseApprovalService;
use App\Modules\Procurement\Support\QuotationAttachment;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

class QuotationAttachmentController
{
    public function __invoke(Request $request, ProcurementQuotation $quotation, PurchaseApprovalService $approvals): BinaryFileResponse
    {
        $actor = $request->user();
        $faculty = $request->routeIs('faculty.procurement.quotations.attachment');
        abort_unless($actor instanceof User && $actor->canAccessPanel(Filament::getPanel($faculty ? 'faculty' : 'admin')), 403);

        $requisition = $quotation->requisition;
        $canvassingStaff = ! $faculty && Canvassing::canAccess();
        $requester = (int) $requisition->requested_by === (int) $actor->id && MySupplyRequests::canAccess()
            && $requisition->purchase_approval_stage !== null && $requisition->purchase_approval_stage !== PurchaseApprovalStage::Canvassing;
        abort_unless($canvassingStaff || $requester || ((int) $requisition->selected_quotation_id === (int) $quotation->id
            && $approvals->awaiting($actor)->whereKey($requisition->id)->exists()), 403);

        $path = $quotation->attachment_path;
        abort_unless(is_string($path) && str_starts_with($path, QuotationAttachment::DIRECTORY.'/'), 404);

        $extension = pathinfo($path, PATHINFO_EXTENSION);
        $disk = Storage::disk('local');
        abort_unless(isset(QuotationAttachment::MIME_TYPES[$extension]) && $disk->exists($path), 404);

        return (new BinaryFileResponse($disk->path($path), headers: [
            'Content-Type' => QuotationAttachment::MIME_TYPES[$extension],
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ], public: false))->setContentDisposition(ResponseHeaderBag::DISPOSITION_INLINE, Str::slug('quotation-'.$quotation->reference).'.'.$extension);
    }
}
