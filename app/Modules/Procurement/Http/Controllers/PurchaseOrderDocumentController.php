<?php

namespace App\Modules\Procurement\Http\Controllers;

use App\Models\User;
use App\Modules\Procurement\Filament\Pages\Procurement;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Support\SchoolTheme;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class PurchaseOrderDocumentController
{
    public function __invoke(Request $request, PurchaseOrder $order, SchoolTheme $theme): Response
    {
        $actor = $request->user();
        abort_unless($actor instanceof User && $actor->canAccessPanel(Filament::getPanel('admin'))
            && Procurement::canAccessScreen('purchase-orders'), 403);

        return response()->view('procurement::purchase-order', [
            'order' => $order->loadMissing(['lines.requisitionLine', 'buyer', 'requisition.reviewer', 'quotation.lines']),
            'theme' => $theme,
        ])->header('Cache-Control', 'private, no-store');
    }
}
