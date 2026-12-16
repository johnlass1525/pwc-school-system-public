<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\HR\Models\Department;
use App\Modules\Payroll\Enums\AssetStatus;
use App\Modules\Payroll\Enums\WarehouseRequestStatus;
use App\Modules\Payroll\Enums\WarehouseRequestType;
use App\Modules\Payroll\Models\Asset;
use App\Modules\Payroll\Models\InventoryItem;
use App\Modules\Payroll\Models\WarehouseRequest;
use App\Modules\Payroll\Services\WarehouseService;
use App\Modules\Procurement\Models\Supplier;
use App\Modules\Procurement\Services\PurchaseOrderService;
use App\Modules\Procurement\Services\QuotationService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class InventoryProcurementSampleSeeder extends Seeder
{
    public function run(WarehouseService $warehouse, QuotationService $quotations, PurchaseOrderService $orders): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('Inventory and Procurement samples are for local and test databases.');
        }

        $summary = DB::transaction(function () use ($warehouse, $quotations, $orders): string {
            $actor = User::query()->firstOrCreate(['username' => 'sample-inventory-procurement'], [
                'name' => 'Sample Inventory and Procurement', 'email' => 'inventory-demo@example.invalid',
                'password' => Str::random(48), 'is_active' => false,
            ]);
            $actor = User::query()->lockForUpdate()->findOrFail($actor->id);
            if ($actor->is_active !== false || $actor->email !== 'inventory-demo@example.invalid') {
                throw new RuntimeException('The reserved sample username is already in use.');
            }
            if (WarehouseRequest::query()->where('requested_by', $actor->id)->exists()) {
                return 'Inventory, Warehouse, and Procurement samples already exist.';
            }
            $actor->assignRole(['warehouse_custodian', 'procurement_officer']);

            $department = Department::query()->firstOrCreate(['code' => 'SAMPLE-ICT'], ['name' => 'Sample ICT Department']);
            Asset::query()->firstOrCreate(['asset_tag' => 'SAMPLE-ASSET-001'], [
                'name' => 'Sample Classroom Projector', 'category' => 'AV Equipment', 'serial_number' => 'SAMPLE-PRJ-001',
                'acquired_on' => today(), 'acquisition_cost' => '22500.00', 'status' => AssetStatus::InUse, 'condition' => 'good',
                'department_id' => $department->id,
            ]);
            Asset::query()->firstOrCreate(['asset_tag' => 'SAMPLE-ASSET-002'], [
                'name' => 'Sample LCD Monitor', 'category' => 'IT Equipment', 'serial_number' => 'SAMPLE-LCD-002',
                'acquired_on' => today(), 'acquisition_cost' => '6500.00', 'status' => AssetStatus::Available, 'condition' => 'new',
            ]);
            $paper = $this->item('SAMPLE-A4', 'Sample A4 Bond Paper', 'ream', 5);
            $pens = $this->item('SAMPLE-PENS', 'Sample Black Pens', 'box', 3);
            $toner = $this->item('SAMPLE-TONER', 'Sample Printer Toner', 'cartridge', 2);

            $supplierA = Supplier::query()->firstOrCreate(['code' => 'SAMPLE-SUP-A'], [
                'name' => 'Sample Aster Office Supplies', 'email' => 'aster-office@example.invalid', 'is_active' => true,
            ]);
            $supplierB = Supplier::query()->firstOrCreate(['code' => 'SAMPLE-SUP-B'], [
                'name' => 'Sample Bay Stationery', 'email' => 'bay-stationery@example.invalid', 'is_active' => true,
            ]);
            $replenishment = $warehouse->submit(WarehouseRequestType::Procurement, [
                'purpose' => 'Sample: Restock A4 bond paper and black pens',
                'items' => [
                    ['inventory_item_id' => $paper->id, 'quantity' => 12],
                    ['inventory_item_id' => $pens->id, 'quantity' => 5],
                ],
            ], $actor);
            $warehouse->review($replenishment, $actor, true, 'Sample shared warehouse replenishment');
            $lineIds = $replenishment->lines()->pluck('id', 'inventory_item_id');
            $quote = $quotations->save($replenishment, $this->quotation($supplierA, 'SAMPLE-QUO-101', 4, [
                $lineIds[$paper->id] => '126.50', $lineIds[$pens->id] => '95.00',
            ]), $actor);
            $quotations->save($replenishment, $this->quotation($supplierB, 'SAMPLE-QUO-102', 2, [
                $lineIds[$paper->id] => '131.00', $lineIds[$pens->id] => '99.00',
            ]), $actor);
            $quotations->select($quote, $actor);
            $order = $orders->create($replenishment, ['quotation_id' => $quote->id], $actor);
            $orders->receive($order, [
                'reference' => 'SAMPLE-DR-101', 'delivered_on' => today()->toDateString(),
                'quantities' => $order->lines()->pluck('quantity', 'id')->all(),
            ], $actor);

            $paperIssue = $this->departmentRequest($department, $actor, $paper, 3, 'Sample: ICT printing supplies');
            $warehouse->review($paperIssue, $actor, true);
            $warehouse->fulfill($paperIssue, $actor, 'SAMPLE-ISSUE-101');

            $penRequest = $this->departmentRequest($department, $actor, $pens, 2, 'Sample: ICT pens awaiting collection');
            $warehouse->review($penRequest, $actor, true);

            $tonerRequest = $warehouse->submit(WarehouseRequestType::Procurement, [
                'purpose' => 'Sample: Compare toner quotations',
                'items' => [['inventory_item_id' => $toner->id, 'quantity' => 4]],
            ], $actor);
            $warehouse->review($tonerRequest, $actor, true);
            $tonerLine = $tonerRequest->lines()->sole();
            $quotations->save($tonerRequest, $this->quotation($supplierA, 'SAMPLE-QUO-201', 5, [$tonerLine->id => '1375.00']), $actor);
            $quotations->save($tonerRequest, $this->quotation($supplierB, 'SAMPLE-QUO-202', 1, [$tonerLine->id => '1420.00']), $actor);

            return 'Created samples. The completed order is '.$order->number().' and the open canvass is '.$tonerRequest->number().'.';
        }, attempts: 3);

        $this->command?->info($summary);
    }

    private function item(string $sku, string $name, string $unit, int $reorderLevel): InventoryItem
    {
        return InventoryItem::query()->firstOrCreate(['sku' => $sku], [
            'name' => $name, 'unit' => $unit, 'reorder_level' => $reorderLevel, 'category' => 'Sample supplies', 'is_active' => true,
        ]);
    }

    /** @param array<int, string> $prices */
    private function quotation(Supplier $supplier, string $reference, int $leadTime, array $prices): array
    {
        return [
            'supplier_id' => $supplier->id, 'reference' => $reference, 'quoted_on' => today()->toDateString(),
            'valid_until' => today()->addDays(30)->toDateString(), 'delivery_days' => $leadTime,
            'terms' => 'Sample quotation for training', 'unit_costs' => $prices,
        ];
    }

    private function departmentRequest(Department $department, User $actor, InventoryItem $item, int $quantity, string $purpose): WarehouseRequest
    {
        $request = WarehouseRequest::query()->create([
            'type' => WarehouseRequestType::Department, 'status' => WarehouseRequestStatus::Pending,
            'department_id' => $department->id, 'requested_by' => $actor->id, 'purpose' => $purpose,
        ]);
        $request->lines()->create(['inventory_item_id' => $item->id, 'quantity' => $quantity, 'unit' => $item->unit]);

        return $request;
    }
}
