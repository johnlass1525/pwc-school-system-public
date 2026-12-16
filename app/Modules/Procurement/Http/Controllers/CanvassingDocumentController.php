<?php

namespace App\Modules\Procurement\Http\Controllers;

use App\Models\User;
use App\Modules\Payroll\Enums\WarehouseRequestType;
use App\Modules\Payroll\Models\WarehouseRequest;
use App\Modules\Procurement\Filament\Pages\Canvassing;
use App\Support\SchoolTheme;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class CanvassingDocumentController
{
    public function __invoke(Request $request, WarehouseRequest $requisition, SchoolTheme $theme): Response
    {
        $actor = $request->user();
        abort_unless($actor instanceof User && $actor->canAccessPanel(Filament::getPanel('admin')) && Canvassing::canAccess(), 403);
        abort_unless($requisition->type === WarehouseRequestType::Procurement, 404);

        $quotations = $requisition->quotations()
            ->with([
                'supplier',
                'lines' => fn ($lines) => $lines->orderBy('warehouse_request_line_id'),
                'lines.requisitionLine.item',
            ])->orderBy('total')->orderBy('id')->get();

        return response()->view('procurement::canvassing-comparison', [
            'requisition' => $requisition->loadMissing(['quotationSelector', 'purchaseOrder']),
            'quotations' => $quotations,
            'selected' => $quotations->firstWhere('id', $requisition->selected_quotation_id),
            'theme' => $theme,
        ])->header('Cache-Control', 'private, no-store');
    }
}
