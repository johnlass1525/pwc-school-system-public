<?php

namespace App\Modules\Procurement\Services;

use App\Models\User;
use App\Modules\HR\Models\Employee;
use App\Modules\Payroll\Enums\WarehouseRequestStatus;
use App\Modules\Payroll\Enums\WarehouseRequestType;
use App\Modules\Payroll\Models\WarehouseRequest;
use App\Modules\Procurement\Enums\PurchaseApprovalStage;
use App\Modules\Procurement\Models\ProcurementQuotation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class PurchaseApprovalService
{
    public const ACCOUNTING_PERMISSION = 'procurement.approve_accounting';

    private const PROCUREMENT_PERMISSION = 'warehouse.approve_procurement';

    private const OVERRIDABLE_STAGES = [PurchaseApprovalStage::UnitHead, PurchaseApprovalStage::Accounting];

    public function hasApprovalAccess(User $actor): bool
    {
        return $this->approvesByPermission($actor) || $this->isUnitHead($actor);
    }

    /** Approves at the accounting or procurement stage (role permissions). */
    public function approvesByPermission(User $actor): bool
    {
        return $actor->canAny([self::ACCOUNTING_PERMISSION, self::PROCUREMENT_PERMISSION]);
    }

    /** Supervises active employees, so approves their purchase requests as unit head. */
    public function isUnitHead(User $actor): bool
    {
        $employeeId = $actor->employee()->active()->value('id');

        return $employeeId !== null && Employee::query()->active()->where('supervisor_id', $employeeId)->exists();
    }

    public function awaiting(User $actor, bool $includeOverrides = false): Builder
    {
        $employeeId = $actor->employee()->active()->value('id');
        $stages = [];
        if ($actor->can(self::ACCOUNTING_PERMISSION)) {
            $stages[] = PurchaseApprovalStage::Accounting->value;
        }
        if ($actor->can(self::PROCUREMENT_PERMISSION)) {
            $stages[] = PurchaseApprovalStage::Procurement->value;
        }

        return WarehouseRequest::query()->where('type', WarehouseRequestType::Procurement)
            ->where('status', WarehouseRequestStatus::Pending)
            ->where(function (Builder $query) use ($actor, $employeeId, $stages, $includeOverrides): void {
                $query->whereIn('purchase_approval_stage', $stages);
                if ($includeOverrides && $actor->can(self::PROCUREMENT_PERMISSION)) {
                    $query->orWhere(fn (Builder $requests): Builder => $requests
                        ->whereIn('purchase_approval_stage', self::OVERRIDABLE_STAGES)
                        ->whereNotNull('selected_quotation_id'));
                }

                if ($employeeId !== null) {
                    $query->orWhere(fn (Builder $requests): Builder => $requests
                        ->where('purchase_approval_stage', PurchaseApprovalStage::UnitHead)
                        ->where('requested_by', '!=', $actor->id)
                        ->whereHas('requester.employee', fn (Builder $employees): Builder => $employees->active()->where('supervisor_id', $employeeId)));
                }
            });
    }

    public function share(WarehouseRequest $record, User $actor): void
    {
        Gate::forUser($actor)->authorize('procurement.manage');

        DB::transaction(function () use ($record, $actor): void {
            $request = $this->lockPending($record);
            $this->requireStage($request, PurchaseApprovalStage::Canvassing);
            if (! $request->quotations()->with('supplier')->get()->contains(fn (ProcurementQuotation $quote): bool => $quote->isCurrent())) {
                throw ValidationException::withMessages(['quotation' => 'Enter at least one current supplier quotation before sending the comparison.']);
            }

            $this->record($request, $actor, 'Shared with requester');
            $request->update(['purchase_approval_stage' => PurchaseApprovalStage::Requester]);
        }, attempts: 3);
    }

    public function confirm(WarehouseRequest $record, User $actor, int $quotationId): void
    {
        DB::transaction(function () use ($record, $actor, $quotationId): void {
            $request = $this->lockPending($record);
            abort_unless((int) $request->requested_by === (int) $actor->id && $actor->can('warehouse.self_request'), 403);
            $this->requireStage($request, PurchaseApprovalStage::Requester);
            $quote = $request->quotations()->with('supplier')->lockForUpdate()->find($quotationId);
            if ($quote === null || ! $quote->isCurrent()) {
                throw ValidationException::withMessages(['quotation_id' => 'Choose a current quotation for this request.']);
            }

            $request->update([
                'selected_quotation_id' => $quote->id, 'quotation_selected_at' => now(), 'quotation_selected_by' => $actor->id,
            ]);
            $this->record($request, $actor, 'Confirmed quotation');
            $request->update(['purchase_approval_stage' => PurchaseApprovalStage::UnitHead]);
        }, attempts: 3);
    }

    public function returnToCanvassing(WarehouseRequest $record, User $actor, string $notes): void
    {
        Validator::validate(['notes' => $notes], ['notes' => ['required', 'string', 'max:1500']]);
        DB::transaction(function () use ($record, $actor, $notes): void {
            $request = $this->lockPending($record, allowApproved: $actor->can('procurement.manage'));
            $stage = $request->purchase_approval_stage;
            abort_unless($actor->can('procurement.manage') || ($stage === PurchaseApprovalStage::Requester
                && (int) $request->requested_by === (int) $actor->id && $actor->can('warehouse.self_request')), 403);
            if ($stage === PurchaseApprovalStage::Canvassing) {
                throw ValidationException::withMessages(['request' => 'This request is already in canvassing.']);
            }
            $this->record($request, $actor, 'Returned to canvassing', $notes);
            $request->update([
                'purchase_approval_stage' => PurchaseApprovalStage::Canvassing, 'status' => WarehouseRequestStatus::Pending,
                'selected_quotation_id' => null, 'quotation_selected_by' => null, 'quotation_selected_at' => null,
                'reviewed_by' => null, 'reviewed_at' => null, 'review_notes' => null,
            ]);
        }, attempts: 3);
    }

    public function decide(WarehouseRequest $record, User $actor, bool $approve, ?string $notes = null, ?PurchaseApprovalStage $expectedStage = null): void
    {
        Validator::validate(['notes' => $notes], ['notes' => [$approve ? 'nullable' : 'required', 'string', 'max:1500']]);
        DB::transaction(function () use ($record, $actor, $approve, $notes, $expectedStage): void {
            $request = $this->lockPending($record);
            $stage = $request->purchase_approval_stage;
            abort_unless($this->canDecide($request, $actor), 403);
            $this->requireStage($request, $expectedStage ?? $record->purchase_approval_stage ?? $stage);
            if ($approve) {
                $this->requireCurrentQuotation($request);
            }

            $this->record($request, $actor, $approve ? 'Approved' : 'Rejected', $notes);
            if (! $approve || $stage === PurchaseApprovalStage::Procurement) {
                $this->completeReview($request, $actor, $approve, $notes);

                return;
            }

            $request->update(['purchase_approval_stage' => $stage->nextApproval()]);
        }, attempts: 3);
    }

    public function canDecide(WarehouseRequest $request, User $actor): bool
    {
        return $this->awaiting($actor)->whereKey($request->id)->exists();
    }

    public function canOverride(WarehouseRequest $request, User $actor): bool
    {
        return $actor->can(self::PROCUREMENT_PERMISSION)
            && $request->type === WarehouseRequestType::Procurement
            && $request->status === WarehouseRequestStatus::Pending
            && in_array($request->purchase_approval_stage, self::OVERRIDABLE_STAGES, true)
            && $request->selected_quotation_id !== null;
    }

    public function override(WarehouseRequest $record, User $actor, ?string $notes = null, ?PurchaseApprovalStage $expectedStage = null): void
    {
        Gate::forUser($actor)->authorize(self::PROCUREMENT_PERMISSION);
        Validator::validate(['notes' => $notes], ['notes' => ['nullable', 'string', 'max:1500']]);

        DB::transaction(function () use ($record, $actor, $notes, $expectedStage): void {
            $request = $this->lockPending($record);
            $this->requireStage($request, $expectedStage ?? $record->purchase_approval_stage ?? $request->purchase_approval_stage);
            if (! in_array($request->purchase_approval_stage, self::OVERRIDABLE_STAGES, true)) {
                throw ValidationException::withMessages(['request' => 'Overrides are available while a request is awaiting Unit Head or Accounting approval.']);
            }

            $this->requireCurrentQuotation($request);
            $this->record($request, $actor, 'Approved by override', $notes);
            $this->completeReview($request, $actor, true, $notes);
        }, attempts: 3);
    }

    private function completeReview(WarehouseRequest $request, User $actor, bool $approve, ?string $notes): void
    {
        $request->update([
            'status' => $approve ? WarehouseRequestStatus::Approved : WarehouseRequestStatus::Rejected,
            'purchase_approval_stage' => $approve ? PurchaseApprovalStage::Approved : $request->purchase_approval_stage,
            'reviewed_by' => $actor->id, 'reviewed_at' => now(), 'review_notes' => $notes,
        ]);
    }

    private function requireCurrentQuotation(WarehouseRequest $request): void
    {
        if (! $request->selectedQuotation?->isCurrent()) {
            throw ValidationException::withMessages(['quotation' => 'The confirmed quotation is unavailable. Procurement can return the request to canvassing.']);
        }
    }

    private function lockPending(WarehouseRequest $record, bool $allowApproved = false): WarehouseRequest
    {
        $request = WarehouseRequest::query()->where('type', WarehouseRequestType::Procurement)->lockForUpdate()->findOrFail($record->id);
        $open = $request->status === WarehouseRequestStatus::Pending
            || ($allowApproved && $request->status === WarehouseRequestStatus::Approved && ! $request->purchaseOrder()->exists());
        if ($request->purchase_approval_stage === null || ! $open) {
            throw ValidationException::withMessages(['request' => 'This request is no longer open in the non-catalog approval workflow.']);
        }

        return $request;
    }

    private function requireStage(WarehouseRequest $request, PurchaseApprovalStage $stage): void
    {
        if ($request->purchase_approval_stage !== $stage) {
            throw ValidationException::withMessages(['request' => 'This request has moved to a different step. Reload it before continuing.']);
        }
    }

    private function record(WarehouseRequest $request, User $actor, string $decision, ?string $notes = null): void
    {
        $request->approvalEvents()->create([
            'stage' => $request->purchase_approval_stage, 'decision' => $decision, 'actor_id' => $actor->id,
            'quotation_id' => $request->selected_quotation_id, 'notes' => $notes,
        ]);
    }
}
