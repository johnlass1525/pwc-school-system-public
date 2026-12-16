<?php

namespace App\Modules\Payroll\Filament;

use App\Modules\HR\Models\Department;
use App\Modules\HR\Models\Employee;
use App\Modules\Payroll\Models\InventoryItem;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;

class WarehouseRequestForm
{
    public static function fields(bool $staffIntake = false): array
    {
        return [
            ...($staffIntake ? [
                Select::make('employee_id')->label('Request for employee')->searchable()
                    ->options(fn (): array => Employee::query()->active()->whereHas('department')
                        ->whereHas('user', fn ($users) => $users->where('is_active', true))
                        ->orderBy('last_name')->orderBy('first_name')->get()
                        ->mapWithKeys(fn (Employee $employee): array => [$employee->id => $employee->full_name.' · '.$employee->employee_no])->all()),
                Select::make('department_id')->label('Department')->searchable()
                    ->options(fn (): array => Department::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->helperText('The selected employee’s department is used automatically.'),
            ] : []),
            Repeater::make('items')->minItems(1)->maxItems(50)->columns(2)->columnSpanFull()->schema([
                Select::make('inventory_item_id')->label('Inventory item')->required()->distinct()->searchable()
                    ->options(fn (): array => InventoryItem::query()->where('is_active', true)->orderBy('name')->get()
                        ->mapWithKeys(fn (InventoryItem $item): array => [$item->id => "{$item->sku} · {$item->name} ({$item->availableQuantity()} {$item->unit} available)"])->all()),
                TextInput::make('quantity')->integer()->required()->minValue(1)->maxValue(InventoryItem::MAX_QUANTITY),
            ]),
            Textarea::make('purpose')->trim()->maxLength(1500)->columnSpanFull(),
        ];
    }
}
