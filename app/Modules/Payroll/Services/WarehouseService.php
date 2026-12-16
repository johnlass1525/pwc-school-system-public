<?php

namespace App\Modules\Payroll\Services;

use App\Models\User;
use App\Modules\Accounts\Support\PageAccess;
use App\Modules\HR\Models\Department;
use App\Modules\HR\Models\Employee;
use App\Modules\Payroll\Enums\StockMovementType;
use App\Modules\Payroll\Enums\WarehouseRequestStatus;
use App\Modules\Payroll\Enums\WarehouseRequestType;
use App\Modules\Payroll\Filament\Pages\MySupplyRequests;
use App\Modules\Payroll\Models\InventoryItem;
use App\Modules\Payroll\Models\WarehouseRequest;
use App\Modules\Payroll\Models\WarehouseRequestLine;
use App\Modules\Procurement\Enums\PurchaseApprovalStage;
use App\Modules\Procurement\Models\PurchaseDelivery;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class WarehouseService
{
    public function __construct(private StockMovementService $stock) {}

    public function departmentFor(User $actor): ?int
    {
        return $actor->employee()->active()->whereHas('department')->value('department_id');
    }

    public function submit(
        WarehouseRequestType $type,
        array $input,
        User $actor,
        ?WarehouseRequest $departmentRequest = null,
        bool $selfService = false,
        bool $onBehalf = false,
    ): WarehouseRequest {
        $staffIntake = ! $selfService && $type->canManageQueue($actor);
        if (! $staffIntake) {
            Gate::forUser($actor)->authorize($selfService || $type === WarehouseRequestType::Procurement ? 'warehouse.self_request' : 'warehouse.request');
        }

        abort_if($departmentRequest !== null && ($type !== WarehouseRequestType::Procurement || ! $staffIntake
            || ! WarehouseRequestType::Department->canReview($actor)), 403);

        abort_if($onBehalf && (! $staffIntake || $departmentRequest !== null), 403);

        $allowNewItems = $type === WarehouseRequestType::Procurement && $departmentRequest === null;
        $data = Validator::validate($input, [
            'employee_id' => [$onBehalf ? 'required' : ($staffIntake && $departmentRequest === null ? 'nullable' : 'prohibited'), 'integer'],
            'department_id' => [$staffIntake && $departmentRequest === null && ! $onBehalf ? 'nullable' : 'prohibited', 'integer'],
            'purpose' => ['nullable', 'string', 'max:1500'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.inventory_item_id' => [$allowNewItems ? 'nullable' : 'required', 'integer', 'min:1'],
            'items.*.requested_item_name' => [$allowNewItems ? 'required_without:items.*.inventory_item_id' : 'prohibited', 'nullable', 'string', 'max:150'],
            'items.*.specifications' => [$allowNewItems ? 'nullable' : 'prohibited', 'string', 'max:1500'],
            'items.*.unit' => [$allowNewItems ? 'nullable' : 'prohibited', 'string', 'max:30'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:'.InventoryItem::MAX_QUANTITY],
        ]);

        return DB::transaction(function () use ($type, $actor, $staffIntake, $data, $departmentRequest): WarehouseRequest {
            $requesterId = $actor->id;
            $department = $type === WarehouseRequestType::Department || ! $staffIntake ? $this->departmentFor($actor) : null;
            if (isset($data['employee_id'])) {
                $employee = Employee::query()->active()->whereHas('department')->with('user')
                    ->whereHas('user', fn ($users) => $users->where('is_active', true))->find($data['employee_id']);
                if ($employee === null) {
                    throw ValidationException::withMessages(['employee_id' => 'Choose an active employee with a user account and department.']);
                }
                $requester = $employee->user;
                if (! $requester->can('warehouse.self_request') || ! PageAccess::allowsPage(MySupplyRequests::PERMISSION, $requester)) {
                    throw ValidationException::withMessages(['employee_id' => 'Grant this employee My Supply Requests access in User Accounts before filing for them.']);
                }
                $requesterId = $requester->id;
                $department = $employee->department_id;
                if (isset($data['department_id']) && (int) $data['department_id'] !== (int) $department) {
                    throw ValidationException::withMessages(['department_id' => 'Choose the selected employee’s department.']);
                }
            } elseif (isset($data['department_id'])) {
                $department = Department::query()->whereKey($data['department_id'])->value('id');
                if ($department === null) {
                    throw ValidationException::withMessages(['department_id' => 'Choose an active department.']);
                }
            }

            if (($type === WarehouseRequestType::Department || ! $staffIntake) && $department === null) {
                throw ValidationException::withMessages(['items' => 'Select a department or link the requester to an active employee department.']);
            }

            if ($departmentRequest !== null) {
                $departmentRequest = WarehouseRequest::query()->where('type', WarehouseRequestType::Department)
                    ->lockForUpdate()->findOrFail($departmentRequest->id);
                $this->requireStatus($departmentRequest, WarehouseRequestStatus::Pending);
                if ($departmentRequest->replenishments()->whereIn('status', [WarehouseRequestStatus::Pending, WarehouseRequestStatus::Approved])->exists()) {
                    throw ValidationException::withMessages(['request' => 'This warehouse request already has an open purchase request.']);
                }
                $department = $departmentRequest->department_id;
            }

            $itemIds = collect($data['items'])->pluck('inventory_item_id')->filter()->map(fn ($id): int => (int) $id);
            if ($itemIds->count() !== $itemIds->unique()->count()) {
                throw ValidationException::withMessages(['items' => 'List each inventory item once.']);
            }
            $hasNewItems = $itemIds->count() < count($data['items']);
            if ($hasNewItems && ($department === null || ! Employee::query()->active()
                ->where('user_id', $requesterId)->where('department_id', $department)->exists())) {
                throw ValidationException::withMessages(['employee_id' => 'Choose an active requesting employee in a department for items outside inventory.']);
            }

            $items = InventoryItem::query()->where('is_active', true)->whereKey($itemIds->all())
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $lines = [];
            foreach ($data['items'] as $key => $line) {
                if (! isset($line['inventory_item_id'])) {
                    $lines[] = [
                        'requested_item_name' => trim($line['requested_item_name']), 'specifications' => $line['specifications'] ?? null,
                        'quantity' => $line['quantity'], 'unit' => trim($line['unit'] ?? '') ?: 'piece',
                    ];

                    continue;
                }
                $item = $items->get($line['inventory_item_id']);
                if ($item === null) {
                    throw ValidationException::withMessages(["items.{$key}.inventory_item_id" => 'Choose an active inventory item.']);
                }
                $lines[] = ['inventory_item_id' => $item->id, 'quantity' => $line['quantity'], 'unit' => $item->unit];
            }

            $requestData = [
                'status' => WarehouseRequestStatus::Pending, 'department_id' => $department,
                'requested_by' => $requesterId, 'submitted_by' => $actor->id, 'purpose' => $data['purpose'] ?? null,
            ];
            if ($type === WarehouseRequestType::Procurement && $department !== null && $departmentRequest === null && ! $hasNewItems) {
                $departmentRequest = WarehouseRequest::query()->create([
                    'type' => WarehouseRequestType::Department, 'waits_for_purchase' => true, ...$requestData,
                ]);
                $departmentRequest->lines()->createMany($lines);
            }

            $request = WarehouseRequest::query()->create([
                'type' => $type, 'department_request_id' => $departmentRequest?->id,
                'purchase_approval_stage' => $hasNewItems ? PurchaseApprovalStage::Canvassing : null, ...$requestData,
            ]);
            $request->lines()->createMany($lines);

            return $request;
        }, attempts: 3);
    }

    public function review(WarehouseRequest $record, User $actor, bool $approve, ?string $notes = null): void
    {
        throw_unless($record->type->canReview($actor), AuthorizationException::class);
        Validator::validate(['review_notes' => $notes], [
            'review_notes' => [$approve ? 'nullable' : 'required', 'string', 'max:1500'],
        ]);

        DB::transaction(function () use ($record, $actor, $approve, $notes): void {
            $request = WarehouseRequest::query()->lockForUpdate()->findOrFail($record->id);
            $this->requireStatus($request, WarehouseRequestStatus::Pending);

            if ($request->purchase_approval_stage !== null) {
                throw ValidationException::withMessages(['request' => 'Use the purchase approval workflow for this request.']);
            }
            if ($request->hasOutstandingPurchase()) {
                throw ValidationException::withMessages(['request' => 'Process the linked purchase request before reviewing this warehouse release.']);
            }

            if ($approve) {
                $lines = $request->lines()->orderBy('inventory_item_id')->get();
                $items = $this->lockItems($lines);
                foreach ($lines as $line) {
                    $item = $items[$line->inventory_item_id];
                    $this->checkItem($line, $item);
                    if ($request->type === WarehouseRequestType::Department) {
                        $available = $item->availableQuantity() + $line->reserved_quantity;
                        if ($line->quantity > $available) {
                            throw ValidationException::withMessages(['request' => "{$item->name} has only {$available} {$item->unit} available."]);
                        }
                        $this->setReservation($line, $item, $line->quantity);
                    }
                }
            } elseif ($request->type === WarehouseRequestType::Department) {
                $this->clearReservations($request);
            }

            $request->update([
                'status' => $approve ? WarehouseRequestStatus::Approved : WarehouseRequestStatus::Rejected,
                'reviewed_by' => $actor->id, 'reviewed_at' => now(), 'review_notes' => $notes,
            ]);
            if (! $approve && $request->type === WarehouseRequestType::Procurement) {
                $this->closeLinkedIssue($request, $actor, rejected: true, notes: $notes);
            }
        }, attempts: 3);
    }

    public function fulfill(WarehouseRequest $record, User $actor, ?string $reference = null): void
    {
        throw_unless(WarehouseRequestType::Department->canReview($actor), AuthorizationException::class);
        Validator::validate(['completion_reference' => $reference], ['completion_reference' => ['nullable', 'string', 'max:100']]);

        DB::transaction(function () use ($record, $actor, $reference): void {
            $request = WarehouseRequest::query()->lockForUpdate()->findOrFail($record->id);
            $this->requireStatus($request, WarehouseRequestStatus::Approved);
            if ($request->type !== WarehouseRequestType::Department) {
                throw ValidationException::withMessages(['request' => 'Record deliveries from the purchase order in Procurement.']);
            }

            $lines = $request->lines()->orderBy('inventory_item_id')->get();
            $items = $this->lockItems($lines);

            foreach ($lines as $line) {
                $item = $items[$line->inventory_item_id];
                $this->checkItem($line, $item);
                if ($line->reserved_quantity !== $line->quantity) {
                    throw ValidationException::withMessages(['request' => "{$item->name} is not fully reserved for this request."]);
                }
                $this->setReservation($line, $item, 0);
                $this->stock->record([
                    'inventory_item_id' => $item->id, 'quantity' => $line->quantity, 'type' => StockMovementType::Issue,
                    'moved_on' => today()->toDateString(), 'department_id' => $request->department_id,
                    'reference' => filled($reference) ? $reference : $request->number(),
                ], $actor, $line);
            }

            $request->update([
                'status' => WarehouseRequestStatus::Issued,
                'completed_by' => $actor->id, 'completed_at' => now(), 'completion_reference' => $reference,
            ]);
        }, attempts: 3);
    }

    /** Post inventory within the purchase order service's delivery transaction. */
    public function receivePurchaseDelivery(WarehouseRequest $request, PurchaseDelivery $delivery, User $actor): void
    {
        Gate::forUser($actor)->authorize('warehouse.manage');
        $departmentLines = $this->pendingDepartmentLines($request);
        $receipts = $delivery->lines()->with('orderLine.requisitionLine')->get();
        $items = $this->lockItems($receipts->map(fn ($receipt) => $receipt->orderLine->requisitionLine));
        foreach ($receipts as $receipt) {
            $line = $receipt->orderLine->requisitionLine;
            $item = $items[$line->inventory_item_id];
            $this->checkItem($line, $item);
            $this->stock->record([
                'inventory_item_id' => $item->id, 'quantity' => $receipt->quantity, 'type' => StockMovementType::Receipt,
                'moved_on' => $delivery->delivered_on->toDateString(), 'reference' => $delivery->reference, 'notes' => $delivery->notes,
            ], $actor, deliveryLine: $receipt);

            $departmentLine = $departmentLines->get($item->id);
            if ($departmentLine !== null && $departmentLine->unit === $line->unit) {
                $allocation = min($receipt->quantity, $departmentLine->quantity - $departmentLine->reserved_quantity);
                $this->setReservation($departmentLine, $item, $departmentLine->reserved_quantity + $allocation);
            }
        }
    }

    public function canCancel(WarehouseRequest $request, User $actor): bool
    {
        if ($request->hasOutstandingPurchase()) {
            return false;
        }

        if ($request->type === WarehouseRequestType::Procurement
            && ($request->relationLoaded('purchaseOrder') ? $request->purchaseOrder !== null : $request->purchaseOrder()->exists())) {
            return false;
        }

        return $request->type->canManageQueue($actor) || ($actor->canAny(['warehouse.request', 'warehouse.self_request'])
            && (int) $request->requested_by === $actor->id && $request->status === WarehouseRequestStatus::Pending
            && (int) $request->department_id === $this->departmentFor($actor));
    }

    public function cancel(WarehouseRequest $record, User $actor): void
    {
        DB::transaction(function () use ($record, $actor): void {
            $request = WarehouseRequest::query()->lockForUpdate()->findOrFail($record->id);
            abort_unless($this->canCancel($request, $actor), 403);
            $this->requireStatus($request, WarehouseRequestStatus::Pending, WarehouseRequestStatus::Approved);

            if ($request->type === WarehouseRequestType::Department) {
                $this->clearReservations($request);
            }

            $request->update(['status' => WarehouseRequestStatus::Cancelled, 'cancelled_by' => $actor->id, 'cancelled_at' => now()]);
            if ($request->type === WarehouseRequestType::Procurement) {
                $this->closeLinkedIssue($request, $actor);
            }
        }, attempts: 3);
    }

    /** Close the pending warehouse release created together with a department purchase. */
    public function closeLinkedIssue(WarehouseRequest $purchase, User $actor, bool $rejected = false, ?string $notes = null): void
    {
        if ($purchase->department_request_id === null) {
            return;
        }

        $release = $purchase->departmentRequest()->where('waits_for_purchase', true)
            ->where('status', WarehouseRequestStatus::Pending)->lockForUpdate()->first();
        if ($release === null) {
            return;
        }

        $this->clearReservations($release);
        $release->update($rejected ? [
            'status' => WarehouseRequestStatus::Rejected, 'reviewed_by' => $actor->id, 'reviewed_at' => now(), 'review_notes' => $notes,
        ] : [
            'status' => WarehouseRequestStatus::Cancelled, 'cancelled_by' => $actor->id, 'cancelled_at' => now(),
        ]);
    }

    private function lockItems(Collection $lines): Collection
    {
        return InventoryItem::query()->whereKey($lines->pluck('inventory_item_id')->all())
            ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
    }

    private function checkItem(WarehouseRequestLine $line, InventoryItem $item): void
    {
        if (! $item->is_active || $line->unit !== $item->unit) {
            throw ValidationException::withMessages(['request' => "{$item->name} is inactive or its unit has changed since the request was filed."]);
        }
    }

    private function pendingDepartmentLines(WarehouseRequest $request): Collection
    {
        if ($request->department_request_id === null) {
            return collect();
        }

        $departmentRequest = $request->departmentRequest()->lockForUpdate()->first();

        return $departmentRequest?->status === WarehouseRequestStatus::Pending
            ? $departmentRequest->lines()->get()->keyBy('inventory_item_id') : collect();
    }

    private function clearReservations(WarehouseRequest $request): void
    {
        $lines = $request->lines()->where('reserved_quantity', '>', 0)->orderBy('inventory_item_id')->get();
        if ($lines->isEmpty()) {
            return;
        }

        $items = $this->lockItems($lines);
        foreach ($lines as $line) {
            $this->setReservation($line, $items[$line->inventory_item_id], 0);
        }
    }

    private function setReservation(WarehouseRequestLine $line, InventoryItem $item, int $quantity): void
    {
        if ($quantity === $line->reserved_quantity) {
            return;
        }

        if ($item->reserved < $line->reserved_quantity) {
            throw ValidationException::withMessages(['request' => "The reservation for {$item->name} no longer matches this request."]);
        }

        $item->forceFill(['reserved' => $item->reserved - $line->reserved_quantity + $quantity])->save();
        $line->forceFill(['reserved_quantity' => $quantity])->save();
    }

    private function requireStatus(WarehouseRequest $request, WarehouseRequestStatus ...$statuses): void
    {
        if (! in_array($request->status, $statuses, true)) {
            throw ValidationException::withMessages(['request' => 'This request has already changed status. Reload the list before trying again.']);
        }
    }
}
