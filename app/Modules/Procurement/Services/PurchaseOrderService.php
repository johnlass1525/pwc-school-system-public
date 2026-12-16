<?php

namespace App\Modules\Procurement\Services;

use App\Models\User;
use App\Modules\Payroll\Enums\WarehouseRequestStatus;
use App\Modules\Payroll\Enums\WarehouseRequestType;
use App\Modules\Payroll\Models\InventoryItem;
use App\Modules\Payroll\Models\WarehouseRequest;
use App\Modules\Payroll\Services\WarehouseService;
use App\Modules\Procurement\Enums\PurchaseApprovalStage;
use App\Modules\Procurement\Enums\PurchaseOrderStatus;
use App\Modules\Procurement\Models\PurchaseDelivery;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Procurement\Models\Supplier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PurchaseOrderService
{
    public function __construct(private WarehouseService $warehouse) {}

    public function create(WarehouseRequest $record, array $input, User $actor): PurchaseOrder
    {
        Gate::forUser($actor)->authorize('procurement.manage');
        $data = Validator::validate($input, [
            'quotation_id' => ['required', 'integer', 'min:1'],
            'expected_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'terms' => ['nullable', 'string', 'max:1500'],
        ]);

        return DB::transaction(function () use ($record, $data, $actor): PurchaseOrder {
            $request = $this->lockApprovedRequest($record->id);
            if ($request->purchaseOrder()->exists()) {
                throw ValidationException::withMessages(['request' => 'This request already has a purchase order.']);
            }

            if ((int) $request->selected_quotation_id !== (int) $data['quotation_id']) {
                throw ValidationException::withMessages(['quotation_id' => 'Select the supplier in Canvassing. If the selection changed, reload the request.']);
            }
            $quotation = $request->quotations()->with('lines')->lockForUpdate()->findOrFail($request->selected_quotation_id);
            $supplier = Supplier::query()->where('is_active', true)->lockForUpdate()->find($quotation->supplier_id);
            if ($supplier === null || ($quotation->valid_until !== null && $quotation->valid_until->lt(today()))) {
                throw ValidationException::withMessages(['quotation_id' => 'Select a current quotation from an active supplier.']);
            }

            $requestLines = $request->lines()->with('item')->get();
            $prices = $quotation->lines->keyBy('warehouse_request_line_id');
            $orderLines = [];
            $releaseLines = [];
            foreach ($requestLines as $line) {
                $quoteLine = $prices->get($line->id);
                $item = $line->item;
                if ($item === null && $request->purchase_approval_stage === PurchaseApprovalStage::Approved && filled($line->requested_item_name)) {
                    $item = InventoryItem::query()->create([
                        'sku' => 'BUY-'.Str::upper((string) Str::ulid()), 'name' => $line->requested_item_name,
                        'category' => 'Purchased items', 'unit' => $line->unit, 'is_active' => true,
                    ]);
                    $line->update(['inventory_item_id' => $item->id]);
                }
                if ($quoteLine === null || ! $item?->is_active || $item->unit !== $line->unit) {
                    throw ValidationException::withMessages(['quotation_id' => 'Check the item, unit of measure, and price on every quotation line.']);
                }
                $orderLines[] = [
                    'warehouse_request_line_id' => $line->id, 'item_name' => $line->displayName(), 'item_code' => $item->sku,
                    'unit' => $line->unit, 'quantity' => $line->quantity, 'unit_cost' => $quoteLine->unit_cost, 'total' => $quoteLine->total,
                ];
                $releaseLines[] = ['inventory_item_id' => $item->id, 'unit' => $line->unit, 'quantity' => $line->quantity];
            }

            if ($request->purchase_approval_stage === PurchaseApprovalStage::Approved && $request->department_request_id === null) {
                $release = WarehouseRequest::query()->create([
                    'type' => WarehouseRequestType::Department, 'status' => WarehouseRequestStatus::Pending,
                    'department_id' => $request->department_id, 'requested_by' => $request->requested_by,
                    'submitted_by' => $request->submitted_by, 'purpose' => $request->purpose, 'waits_for_purchase' => true,
                ]);
                $release->lines()->createMany($releaseLines);
                $request->update(['department_request_id' => $release->id]);
            }

            $order = $request->purchaseOrder()->create([
                'supplier_id' => $supplier->id, 'supplier_name' => $supplier->name, 'supplier_address' => $supplier->address,
                'ordered_by' => $actor->id, 'ordered_on' => today(), 'expected_on' => $data['expected_on'] ?? null,
                'procurement_quotation_id' => $quotation->id, 'quotation_reference' => $quotation->reference,
                'terms' => $data['terms'] ?? $quotation->terms, 'total' => $quotation->total, 'status' => PurchaseOrderStatus::Ordered,
            ]);
            $order->lines()->createMany($orderLines);

            return $order;
        }, attempts: 3);
    }

    public function receive(PurchaseOrder $record, array $input, User $actor): PurchaseDelivery
    {
        Gate::forUser($actor)->authorize('warehouse.manage');
        $data = Validator::validate($input, [
            'reference' => ['required', 'string', 'max:100'],
            'delivered_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:1500'],
            'quantities' => ['required', 'array'],
            'quantities.*' => ['nullable', 'integer', 'min:0', 'max:'.InventoryItem::MAX_QUANTITY],
        ]);
        $quantities = collect($data['quantities'])->filter(fn ($quantity): bool => (int) $quantity > 0);
        if ($quantities->isEmpty()) {
            throw ValidationException::withMessages(['quantities' => 'Enter at least one quantity received.']);
        }

        return DB::transaction(function () use ($record, $data, $actor, $quantities): PurchaseDelivery {
            $request = $this->lockApprovedRequest($record->warehouse_request_id);
            $order = $request->purchaseOrder()->lockForUpdate()->findOrFail($record->id);
            if (! $order->status->isOpen()) {
                throw ValidationException::withMessages(['request' => 'This purchase order is closed.']);
            }
            if ($data['delivered_on'] < $order->ordered_on->toDateString()) {
                throw ValidationException::withMessages(['delivered_on' => 'The delivery date must be on or after the purchase order date.']);
            }
            $reference = trim($data['reference']);
            if ($reference === '' || $order->deliveries()->whereRaw('LOWER(reference) = ?', [mb_strtolower($reference)])->exists()) {
                throw ValidationException::withMessages(['reference' => 'Enter a delivery reference that has not been recorded for this order.']);
            }

            $orderLines = $order->lines()->get()->keyBy('id');
            foreach ($quantities as $id => $quantity) {
                $line = $orderLines->get($id);
                if ($line === null || (int) $quantity > $line->remainingQuantity()) {
                    throw ValidationException::withMessages(['quantities' => 'Received quantities must be within the outstanding amounts on this order.']);
                }
            }

            $delivery = $order->deliveries()->create([
                'reference' => $reference, 'delivered_on' => $data['delivered_on'], 'received_by' => $actor->id, 'notes' => $data['notes'] ?? null,
            ]);
            foreach ($quantities as $id => $quantity) {
                $line = $orderLines[$id];
                $delivery->lines()->create(['purchase_order_line_id' => $id, 'quantity' => $quantity]);
                $line->update(['received_quantity' => $line->received_quantity + (int) $quantity]);
            }

            $this->warehouse->receivePurchaseDelivery($request, $delivery, $actor);
            $isComplete = ! $orderLines->contains(fn ($line): bool => $line->remainingQuantity() > 0);
            $order->update(['status' => $isComplete ? PurchaseOrderStatus::Received : PurchaseOrderStatus::PartiallyReceived]);
            if ($isComplete) {
                $request->update([
                    'status' => WarehouseRequestStatus::Received, 'completed_by' => $actor->id,
                    'completed_at' => now(), 'completion_reference' => $reference,
                ]);
            }

            return $delivery;
        }, attempts: 3);
    }

    public function cancel(PurchaseOrder $record, string $reason, User $actor): void
    {
        Gate::forUser($actor)->authorize('procurement.manage');
        $reason = trim($reason);
        Validator::validate(['reason' => $reason], ['reason' => ['required', 'string', 'max:1500']]);

        DB::transaction(function () use ($record, $reason, $actor): void {
            $request = $this->lockApprovedRequest($record->warehouse_request_id);
            $order = $request->purchaseOrder()->lockForUpdate()->findOrFail($record->id);
            if ($order->status !== PurchaseOrderStatus::Ordered || $order->deliveries()->exists()) {
                throw ValidationException::withMessages(['reason' => 'Only orders with no deliveries may be cancelled.']);
            }

            $order->update([
                'status' => PurchaseOrderStatus::Cancelled, 'cancelled_by' => $actor->id,
                'cancelled_at' => now(), 'cancellation_reason' => $reason,
            ]);
            $request->update(['status' => WarehouseRequestStatus::Cancelled, 'cancelled_by' => $actor->id, 'cancelled_at' => now()]);
            $this->warehouse->closeLinkedIssue($request, $actor);
        }, attempts: 3);
    }

    private function lockApprovedRequest(int $id): WarehouseRequest
    {
        $request = WarehouseRequest::query()->where('type', WarehouseRequestType::Procurement)->lockForUpdate()->findOrFail($id);
        if ($request->status !== WarehouseRequestStatus::Approved
            || ($request->purchase_approval_stage !== null && $request->purchase_approval_stage !== PurchaseApprovalStage::Approved)) {
            throw ValidationException::withMessages(['request' => 'The purchase request must be approved and open.']);
        }

        return $request;
    }
}
