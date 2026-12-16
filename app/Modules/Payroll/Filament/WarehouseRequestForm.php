<?php

namespace App\Modules\Payroll\Filament;

use App\Modules\HR\Models\Department;
use App\Modules\HR\Models\Employee;
use App\Modules\Payroll\Models\InventoryItem;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;

class WarehouseRequestForm
{
    public static function fields(bool $staffIntake = false, bool $allowNewItems = false, bool $onBehalf = false): array
    {
        return [
            ...($onBehalf ? [
                Select::make('employee_id')->label('Employee')->required()->searchable()
                    ->helperText('The request will appear in this employee’s My Supply Requests. Their department is used automatically.')
                    ->options(fn (): array => Employee::query()->active()->whereHas('department')
                        ->whereHas('user', fn ($users) => $users->where('is_active', true))
                        ->orderBy('last_name')->orderBy('first_name')->get()
                        ->mapWithKeys(fn (Employee $employee): array => [$employee->id => $employee->full_name.' · '.$employee->employee_no])->all()),
            ] : []),
            ...($staffIntake && ! $onBehalf ? [
                Select::make('department_id')->label('Department')->searchable()
                    ->options(fn (): array => Department::query()->orderBy('name')->pluck('name', 'id')->all()),
            ] : []),
            Repeater::make('items')->minItems(1)->maxItems(50)->columns(2)->columnSpanFull()->schema([
                Select::make('inventory_item_id')->label('Inventory item')->required(! $allowNewItems)->distinct(! $allowNewItems)->searchable()->live()
                    ->placeholder($allowNewItems ? 'Choose inventory or enter a new item below' : 'Select an item')
                    ->options(fn (): array => InventoryItem::query()->where('is_active', true)->orderBy('name')->get()
                        ->mapWithKeys(fn (InventoryItem $item): array => [$item->id => "{$item->sku} · {$item->name} ({$item->availableQuantity()} {$item->unit} available)"])->all()),
                TextInput::make('quantity')->integer()->required()->minValue(1)->maxValue(InventoryItem::MAX_QUANTITY),
                ...($allowNewItems ? [
                    TextInput::make('requested_item_name')->label('New item name')->trim()->maxLength(150)
                        ->visible(fn (Get $get): bool => blank($get('inventory_item_id')))->required(),
                    TextInput::make('unit')->label('Unit')->default('piece')->trim()->maxLength(30)
                        ->visible(fn (Get $get): bool => blank($get('inventory_item_id'))),
                    Textarea::make('specifications')->label('Specifications or requirements')->trim()->maxLength(1500)->columnSpanFull()
                        ->visible(fn (Get $get): bool => blank($get('inventory_item_id'))),
                ] : []),
            ]),
            Textarea::make('purpose')->trim()->maxLength(1500)->columnSpanFull(),
        ];
    }
}
