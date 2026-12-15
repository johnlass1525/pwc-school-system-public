<?php

namespace App\Modules\Payroll\Services;

use App\Models\User;
use App\Modules\Payroll\Enums\StockMovementType;
use App\Modules\Payroll\Models\InventoryItem;
use App\Modules\Payroll\Models\StockMovement;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StockMovementService
{
    public function record(array $input, User $recorder): StockMovement
    {
        $data = Validator::validate($input, [
            'inventory_item_id' => ['required', 'integer'],
            'type' => ['required', Rule::enum(StockMovementType::class)],
            'moved_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'quantity' => ['required', 'integer', 'min:1', 'max:'.InventoryItem::MAX_QUANTITY],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'reference' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:1500'],
        ]);
        $type = $data['type'] instanceof StockMovementType ? $data['type'] : StockMovementType::from($data['type']);
        if ($type->requiresNote() && blank($data['notes'] ?? null)) {
            throw ValidationException::withMessages(['notes' => 'Enter a reason for the adjustment.']);
        }

        return DB::transaction(function () use ($data, $type, $recorder): StockMovement {
            $item = InventoryItem::query()->lockForUpdate()->find($data['inventory_item_id']);
            if ($item === null || ! $item->is_active) {
                throw ValidationException::withMessages(['inventory_item_id' => 'Choose an active inventory item.']);
            }

            $quantity = (int) $data['quantity'];
            $balance = $item->on_hand + ($type->addsStock() ? $quantity : -$quantity);
            if ($balance < 0) {
                throw ValidationException::withMessages(['quantity' => "Only {$item->on_hand} {$item->unit} on hand."]);
            }
            if ($balance > InventoryItem::MAX_QUANTITY) {
                throw ValidationException::withMessages(['quantity' => 'The resulting stock balance is too large.']);
            }

            $movement = $item->movements()->create([
                'type' => $type, 'moved_on' => $data['moved_on'], 'quantity' => $quantity, 'balance_after' => $balance,
                'department_id' => $data['department_id'] ?? null, 'recorded_by' => $recorder->id,
                'reference' => $data['reference'] ?? null, 'notes' => $data['notes'] ?? null,
            ]);
            $item->forceFill(['on_hand' => $balance])->save();

            return $movement;
        }, attempts: 3);
    }
}
