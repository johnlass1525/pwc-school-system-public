<?php

namespace App\Modules\Procurement\Services;

use App\Models\User;
use App\Modules\Payroll\Enums\WarehouseRequestStatus;
use App\Modules\Payroll\Enums\WarehouseRequestType;
use App\Modules\Payroll\Models\WarehouseRequest;
use App\Modules\Procurement\Enums\PurchaseApprovalStage;
use App\Modules\Procurement\Models\ProcurementQuotation;
use App\Modules\Procurement\Models\Supplier;
use App\Modules\Procurement\Support\QuotationAttachment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class QuotationService
{
    private const MAX_CENTS = 999_999_999_999;

    public function save(WarehouseRequest $record, array $input, User $actor, ?ProcurementQuotation $existing = null): ProcurementQuotation
    {
        Gate::forUser($actor)->authorize('procurement.manage');
        $data = Validator::validate($input, [
            'supplier_id' => ['required', 'integer'],
            'reference' => ['required', 'string', 'max:100'],
            'quoted_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'valid_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:quoted_on'],
            'delivery_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'terms' => ['nullable', 'string', 'max:1500'],
            'unit_costs' => ['required', 'array'],
            'unit_costs.*' => ['required', 'regex:/^\d{1,10}(?:\.\d{1,2})?$/', 'numeric', 'min:0.01'],
            'offers' => ['nullable', 'array'],
            'offers.*' => ['nullable', 'string', 'max:1500'],
            'attachment' => ['nullable', 'file', 'mimetypes:'.implode(',', QuotationAttachment::MIME_TYPES), 'max:'.QuotationAttachment::MAX_KILOBYTES],
        ]);

        return DB::transaction(function () use ($record, $data, $actor, $existing): ProcurementQuotation {
            $request = $this->lockOpenRequest($record->id);
            if ($request->purchase_approval_stage !== null && $request->purchase_approval_stage !== PurchaseApprovalStage::Canvassing) {
                throw ValidationException::withMessages(['request' => 'Return the request to canvassing before revising quotations already shared.']);
            }
            $quotation = $existing === null ? $request->quotations()->make() : $request->quotations()->lockForUpdate()->findOrFail($existing->id);
            $supplier = Supplier::query()->where('is_active', true)->lockForUpdate()->find($data['supplier_id']);
            if ($supplier === null) {
                throw ValidationException::withMessages(['supplier_id' => 'Choose an active supplier.']);
            }
            if ($request->quotations()->where('supplier_id', $supplier->id)->when($quotation->exists, fn ($query) => $query->whereKeyNot($quotation->id))->exists()) {
                throw ValidationException::withMessages(['supplier_id' => 'This supplier already has a quotation for the request. Edit the existing quotation to update it.']);
            }

            $requestLines = $request->lines()->get();
            $prices = $data['unit_costs'];
            if ($requestLines->isEmpty() || $requestLines->count() !== count($prices)) {
                throw ValidationException::withMessages(['unit_costs' => 'Enter a unit price for every requested item.']);
            }

            $totalCents = 0;
            $quoteLines = [];
            foreach ($requestLines as $line) {
                if (! isset($prices[$line->id])) {
                    throw ValidationException::withMessages(['unit_costs' => 'Enter a unit price for every requested item.']);
                }
                [$whole, $fraction] = array_pad(explode('.', (string) $prices[$line->id], 2), 2, '0');
                $unitCents = (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
                if ($unitCents > intdiv(self::MAX_CENTS - $totalCents, $line->quantity)) {
                    throw ValidationException::withMessages(['unit_costs' => 'The quotation exceeds the supported total.']);
                }
                $amount = $unitCents * $line->quantity;
                $totalCents += $amount;
                $quoteLines[$line->id] = [
                    'unit_cost' => $this->decimal($unitCents), 'total' => $this->decimal($amount), 'offer_details' => $data['offers'][$line->id] ?? null,
                ];
            }

            $quotation->fill([
                'supplier_id' => $supplier->id, 'reference' => trim($data['reference']),
                'quoted_on' => $data['quoted_on'], 'valid_until' => $data['valid_until'] ?? null, 'delivery_days' => $data['delivery_days'] ?? null,
                'terms' => $data['terms'] ?? null, 'total' => $this->decimal($totalCents),
            ]);
            if (! $quotation->exists) {
                $quotation->entered_by = $actor->id;
            }
            if (isset($data['attachment'])) {
                $disk = Storage::disk('local');
                $oldPath = $quotation->attachment_path;
                $newPath = QuotationAttachment::store($data['attachment']);
                DB::afterRollBack(fn () => $disk->delete($newPath));
                if ($oldPath !== null) {
                    DB::afterCommit(fn () => $disk->delete($oldPath));
                }
                $quotation->attachment_path = $newPath;
            }
            $quotation->save();
            foreach ($quoteLines as $id => $line) {
                $quotation->lines()->updateOrCreate(['warehouse_request_line_id' => $id], $line);
            }

            if ($request->selected_quotation_id !== null && (int) $request->selected_quotation_id === $quotation->id) {
                $request->update(['selected_quotation_id' => null, 'quotation_selected_by' => null, 'quotation_selected_at' => null]);
            }

            return $quotation;
        }, attempts: 3);
    }

    public function select(ProcurementQuotation $quotation, User $actor): void
    {
        Gate::forUser($actor)->authorize('procurement.manage');
        DB::transaction(function () use ($quotation, $actor): void {
            $request = $this->lockOpenRequest($quotation->warehouse_request_id);
            if ($request->purchase_approval_stage !== null) {
                throw ValidationException::withMessages(['request' => 'The requesting employee must confirm a quotation for this purchase.']);
            }
            $quote = $request->quotations()->with('supplier')->lockForUpdate()->findOrFail($quotation->id);
            if (! $quote->isCurrent()) {
                throw ValidationException::withMessages(['quotation' => 'Select a current quotation from an active supplier.']);
            }
            $request->update(['selected_quotation_id' => $quote->id, 'quotation_selected_by' => $actor->id, 'quotation_selected_at' => now()]);
        }, attempts: 3);
    }

    private function lockOpenRequest(int $id): WarehouseRequest
    {
        $request = WarehouseRequest::query()->where('type', WarehouseRequestType::Procurement)->lockForUpdate()->findOrFail($id);
        if (! in_array($request->status, [WarehouseRequestStatus::Pending, WarehouseRequestStatus::Approved], true) || $request->purchaseOrder()->exists()) {
            throw ValidationException::withMessages(['request' => 'Quotations can only change while a purchase request is open and has no order.']);
        }

        return $request;
    }

    private function decimal(int $cents): string
    {
        return sprintf('%d.%02d', intdiv($cents, 100), $cents % 100);
    }
}
