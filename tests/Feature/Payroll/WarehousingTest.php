<?php

namespace Tests\Feature\Payroll;

use App\Models\User;
use App\Modules\HR\Models\Department;
use App\Modules\Payroll\Enums\WarehouseRequestStatus;
use App\Modules\Payroll\Enums\WarehouseRequestType;
use App\Modules\Payroll\Filament\Pages\AssetInventory;
use App\Modules\Payroll\Filament\Pages\Warehousing;
use App\Modules\Payroll\Models\InventoryItem;
use App\Modules\Payroll\Models\StockMovement;
use App\Modules\Payroll\Models\WarehouseRequest;
use App\Modules\Payroll\Services\StockMovementService;
use App\Modules\Payroll\Services\WarehouseService;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Procurement\Models\Supplier;
use App\Modules\Procurement\Services\PurchaseOrderService;
use App\Modules\Procurement\Services\QuotationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Feature\HR\HrTestCase;

class WarehousingTest extends HrTestCase
{
    public function test_custodian_requests_and_receives_approved_procurement_into_available_stock(): void
    {
        $custodian = $this->userWithRole('warehouse_custodian');
        $procurement = $this->userWithRole('procurement_officer');
        $this->actingAs($custodian);
        $url = Warehousing::getUrl(['screen' => 'procurement-requests']);
        $this->get($url)->assertOk()->assertSee(['Warehousing', 'Procurement Requests', 'Request replenishment']);
        Livewire::test(Warehousing::class)->callTableAction('create', data: [
            'sku' => 'PAPER-A4', 'name' => 'A4 bond paper', 'category' => 'Supplies', 'unit' => 'ream',
        ])->assertHasNoTableActionErrors();
        $item = InventoryItem::query()->sole();
        $page = Livewire::withQueryParams(['screen' => 'procurement-requests'])->test(Warehousing::class)
            ->callTableAction('create', data: ['purpose' => 'Keep stock for any department', 'items' => [
                ['inventory_item_id' => $item->id, 'quantity' => 12],
            ]])->assertHasNoTableActionErrors();

        $request = WarehouseRequest::query()->sole();
        $this->assertSame(WarehouseRequestStatus::Pending, $request->status);
        $this->assertNull($request->department_id);
        $page->assertTableActionHidden('approve', $request)->assertTableActionHidden('createOrder', $request);
        $service = app(WarehouseService::class);
        try {
            $service->review($request, $custodian, true);
            $this->fail('A custodian cannot approve procurement without approval access.');
        } catch (AuthorizationException) {
            $this->assertSame(WarehouseRequestStatus::Pending, $request->fresh()->status);
        }

        $this->actingAs($procurement);
        Livewire::withQueryParams(['screen' => 'procurement-requests'])->test(Warehousing::class)
            ->assertTableActionVisible('create')->callTableAction('approve', $request, data: ['review_notes' => 'Approved for replenishment'])
            ->assertNotified('Request approved');
        $this->assertSame($procurement->id, $request->fresh()->reviewed_by);
        $this->assertSame(0, $item->fresh()->on_hand);

        $purchaseOrder = $this->orderRequest($request, $procurement);
        $this->actingAs($custodian);
        $delivery = app(PurchaseOrderService::class)->receive($purchaseOrder, [
            'reference' => 'DR-12', 'delivered_on' => today()->toDateString(),
            'quantities' => [$purchaseOrder->lines()->sole()->id => 12],
        ], $custodian);
        $request->refresh();
        $this->assertSame(WarehouseRequestStatus::Received, $request->status);
        $this->assertSame($custodian->id, $request->completed_by);
        $this->assertSame(12, $item->fresh()->availableQuantity());
        $movement = $delivery->lines()->sole()->movement;
        $this->assertSame('DR-12', $movement->reference);
        $this->assertSame(12, $movement->balance_after);
        $this->get(AssetInventory::getUrl(['screen' => 'stock-movements']))->assertOk()->assertSee(['DR-12', $request->number()]);

        try {
            $service->fulfill($request, $custodian);
            $this->fail('A received request cannot add stock a second time.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('payroll_stock_movements', 1);
        }
    }

    public function test_department_approvals_reserve_stock_until_issue_and_limit_visibility_to_the_department(): void
    {
        $department = Department::query()->create(['code' => 'ICT', 'name' => 'ICT']);
        $other = Department::query()->create(['code' => 'LIB', 'name' => 'Library']);
        $requester = $this->userWithRole('teacher');
        $outsider = $this->userWithRole('teacher');
        $custodian = $this->userWithRole('warehouse_custodian');
        $this->hire(['user_id' => $requester->id, 'department_id' => $department->id]);
        $this->hire(['user_id' => $outsider->id, 'department_id' => $other->id]);
        $item = InventoryItem::query()->create(['sku' => 'A4', 'name' => 'Bond paper', 'category' => 'Supplies', 'unit' => 'ream']);
        $stock = app(StockMovementService::class);
        $stock->record(['inventory_item_id' => $item->id, 'type' => 'receipt', 'quantity' => 12, 'moved_on' => today()->toDateString()], $custodian);
        $service = app(WarehouseService::class);

        $this->actingAs($requester);
        Livewire::withQueryParams(['screen' => 'department-requests'])->test(Warehousing::class)
            ->callTableAction('create', data: ['purpose' => 'ICT printing', 'items' => [
                ['inventory_item_id' => $item->id, 'quantity' => 3],
            ]])->assertHasNoTableActionErrors();
        $request = WarehouseRequest::query()->sole();
        $this->assertSame($department->id, $request->department_id);
        $this->get(Warehousing::requestUrl($request))->assertOk()->assertSee($request->number());
        $this->get(Warehousing::getUrl(['screen' => 'procurement-requests']))->assertForbidden();

        $this->actingAs($outsider);
        $this->get(Warehousing::requestUrl($request))->assertOk()->assertDontSee($request->number());

        $this->actingAs($custodian);
        $page = Livewire::withQueryParams(['screen' => 'department-requests'])->test(Warehousing::class)
            ->callTableAction('approve', $request)->assertNotified('Request approved');
        $this->assertSame(12, $item->fresh()->on_hand);
        $this->assertSame(3, $item->fresh()->reserved);
        $this->assertSame(9, $item->fresh()->availableQuantity());

        try {
            $stock->record(['inventory_item_id' => $item->id, 'type' => 'issue', 'quantity' => 10, 'moved_on' => today()->toDateString()], $custodian);
            $this->fail('A manual issue must respect stock reserved for approved requests.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('Only 9 ream available', $exception->errors()['quantity'][0]);
        }

        $page->callTableAction('fulfill', $request->fresh())->assertNotified('Stock issued');
        $movement = $request->lines()->sole()->movement;
        $this->assertSame($department->id, $movement->department_id);
        $this->assertSame(3, $movement->quantity);
        $this->assertSame(9, $movement->balance_after);
        $this->assertSame(WarehouseRequestStatus::Issued, $request->fresh()->status);
        $this->assertSame(0, $item->fresh()->reserved);
        $this->get(Warehousing::requestUrl($request))->assertOk()->assertSee(['Request history', '3 ream', 'Stock after movement', 'ICT']);

        $approved = $service->submit(WarehouseRequestType::Department, ['items' => [['inventory_item_id' => $item->id, 'quantity' => 4]]], $requester);
        $service->review($approved, $custodian, true);
        $this->assertSame(5, $item->fresh()->availableQuantity());
        $service->cancel($approved, $custodian);
        $this->assertSame(WarehouseRequestStatus::Cancelled, $approved->fresh()->status);
        $this->assertSame(9, $item->fresh()->availableQuantity());
        $this->assertSame(2, StockMovement::query()->count());
    }

    public function test_multi_item_request_rolls_back_when_one_item_cannot_be_reserved(): void
    {
        $department = Department::query()->create(['code' => 'ICT', 'name' => 'ICT']);
        $actor = $this->userWithRole('warehouse_custodian');
        $this->hire(['user_id' => $actor->id, 'department_id' => $department->id]);
        $first = InventoryItem::query()->create(['sku' => 'PAPER', 'name' => 'Paper', 'category' => 'Supplies', 'unit' => 'ream']);
        $second = InventoryItem::query()->create(['sku' => 'PEN', 'name' => 'Pen', 'category' => 'Supplies', 'unit' => 'box']);
        app(StockMovementService::class)->record([
            'inventory_item_id' => $first->id, 'quantity' => 12, 'type' => 'receipt', 'moved_on' => today()->toDateString(),
        ], $actor);
        $service = app(WarehouseService::class);
        $request = $service->submit(WarehouseRequestType::Department, ['items' => [
            ['inventory_item_id' => $first->id, 'quantity' => 3],
            ['inventory_item_id' => $second->id, 'quantity' => 1],
        ]], $actor);

        try {
            $service->review($request, $actor, true);
            $this->fail('Approval must fail if an item is out of stock.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('Pen has only 0 box available', $exception->errors()['request'][0]);
        }
        $this->assertSame(WarehouseRequestStatus::Pending, $request->fresh()->status);
        $this->assertSame(0, $first->fresh()->reserved);
        $this->assertDatabaseCount('payroll_stock_movements', 1);

        $this->actingAs($actor);
        Livewire::withQueryParams(['screen' => 'department-requests'])->test(Warehousing::class)
            ->callTableAction('replenish', $request)->assertNotified('Procurement request submitted');
        $replenishment = WarehouseRequest::query()->where('type', WarehouseRequestType::Procurement)->sole();
        $this->assertTrue($replenishment->departmentRequest->is($request));
        $shortage = $replenishment->lines()->sole();
        $this->assertSame($second->id, $shortage->inventory_item_id);
        $this->assertSame(1, $shortage->quantity);

        $procurement = $this->userWithRole('procurement_officer');
        $service->review($replenishment, $procurement, true);
        $purchaseOrder = $this->orderRequest($replenishment, $procurement);
        app(PurchaseOrderService::class)->receive($purchaseOrder, [
            'reference' => 'DR-1', 'delivered_on' => today()->toDateString(),
            'quantities' => [$purchaseOrder->lines()->sole()->id => 1],
        ], $actor);
        $this->assertSame(1, $second->fresh()->on_hand);
        $this->assertSame(1, $second->fresh()->reserved);
        $this->assertSame(0, $second->fresh()->availableQuantity());
        $this->get(Warehousing::requestUrl($request))->assertOk()->assertSee(['Held for this request', $replenishment->number()]);
        $this->get(Warehousing::requestUrl($replenishment))->assertOk()->assertSee(['Linked department request', $request->number()]);

        $service->review($request, $actor, true);
        $this->assertSame(1, $second->fresh()->reserved);
        $service->fulfill($request, $actor);
        $this->assertSame(0, $second->fresh()->on_hand);
        $this->assertSame(0, $second->fresh()->reserved);
        $this->assertSame(9, $first->fresh()->on_hand);
    }

    private function orderRequest(WarehouseRequest $request, User $buyer): PurchaseOrder
    {
        $supplier = Supplier::query()->create(['code' => 'SUP', 'name' => 'Office Supplies', 'is_active' => true]);

        $quotations = app(QuotationService::class);
        $quote = $quotations->save($request, [
            'supplier_id' => $supplier->id, 'reference' => 'QUOTE-01', 'quoted_on' => today()->toDateString(),
            'unit_costs' => $request->lines()->get()->mapWithKeys(fn ($line): array => [$line->id => '15.00'])->all(),
        ], $buyer);
        $quotations->select($quote, $buyer);

        return app(PurchaseOrderService::class)->create($request, ['quotation_id' => $quote->id], $buyer);
    }
}
