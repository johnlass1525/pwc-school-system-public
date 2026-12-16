<?php

namespace Tests\Feature\Procurement;

use App\Modules\Payroll\Enums\WarehouseRequestStatus;
use App\Modules\Payroll\Enums\WarehouseRequestType;
use App\Modules\Payroll\Filament\Pages\AssetInventory;
use App\Modules\Payroll\Filament\Pages\Warehousing;
use App\Modules\Payroll\Models\InventoryItem;
use App\Modules\Payroll\Models\StockMovement;
use App\Modules\Payroll\Services\WarehouseService;
use App\Modules\Procurement\Enums\PurchaseOrderStatus;
use App\Modules\Procurement\Filament\Pages\Canvassing;
use App\Modules\Procurement\Filament\Pages\Procurement;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Procurement\Models\Supplier;
use App\Modules\Procurement\Services\PurchaseOrderService;
use App\Modules\Procurement\Services\QuotationService;
use Dom\HTMLDocument;
use Filament\Actions\Testing\TestAction;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Feature\HR\HrTestCase;

class ProcurementTest extends HrTestCase
{
    public function test_staff_can_order_an_approved_request_and_receive_it_in_multiple_deliveries(): void
    {
        $this->travelTo('2026-12-16 09:00:00');
        $custodian = $this->userWithRole('warehouse_custodian');
        $buyer = $this->userWithRole('procurement_officer');
        $paper = InventoryItem::query()->create(['sku' => 'A4', 'name' => 'A4 bond paper', 'category' => 'Supplies', 'unit' => 'ream']);
        $pens = InventoryItem::query()->create(['sku' => 'PENS', 'name' => 'Pens', 'category' => 'Supplies', 'unit' => 'box']);
        $warehouse = app(WarehouseService::class);
        $request = $warehouse->submit(WarehouseRequestType::Procurement, ['items' => [
            ['inventory_item_id' => $paper->id, 'quantity' => 12],
            ['inventory_item_id' => $pens->id, 'quantity' => 2],
        ]], $custodian);
        $this->actingAs($buyer);

        $response = $this->get(Procurement::getUrl(['screen' => 'suppliers']))->assertOk();
        $document = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR);
        $group = $document->querySelector('[data-group-label="Procurement"]');
        $this->assertNotNull($group);
        $this->assertSame('Asset & Inventory', $group->previousElementSibling?->getAttribute('data-group-label'));
        foreach (['Purchase Requests', 'Canvassing', 'Purchase Orders', 'Deliveries', 'Suppliers'] as $label) {
            $this->assertStringContainsString($label, $group->textContent);
        }

        Livewire::withQueryParams(['screen' => 'suppliers'])->test(Procurement::class)
            ->callTableAction('create', data: ['code' => 'SUP-01', 'name' => 'School Supply Company', 'email' => 'sales@example.test'])
            ->assertHasNoTableActionErrors();
        $supplier = Supplier::query()->sole();
        $requestPage = Livewire::withQueryParams(['screen' => 'procurement-requests'])->test(Warehousing::class);
        $requestPage->assertTableActionHidden('createOrder', $request)
            ->callTableAction('approve', $request)->assertNotified('Request approved');
        $requestPage->assertTableActionHidden('createOrder', $request->fresh());
        $otherSupplier = Supplier::query()->create(['code' => 'SUP-02', 'name' => 'Other Office Supplies', 'is_active' => true]);
        $lines = $request->lines()->pluck('id', 'inventory_item_id');
        $quoteData = [
            'supplier_id' => $supplier->id, 'reference' => 'Q-008', 'quoted_on' => '2026-12-16', 'delivery_days' => 2,
            'unit_costs' => [$lines[$paper->id] => '125.25', $lines[$pens->id] => '90.10'],
        ];
        Livewire::withQueryParams(['request' => $request->id])->test(Canvassing::class)
            ->callTableAction('addQuotation', data: $quoteData)->assertNotified('Quotation saved');
        $selected = $request->quotations()->sole();
        $other = app(QuotationService::class)->save($request, array_replace($quoteData, [
            'supplier_id' => $otherSupplier->id, 'reference' => 'Q-009', 'delivery_days' => 5,
            'unit_costs' => [$lines[$paper->id] => '115.00', $lines[$pens->id] => '85.00'],
        ]), $buyer);
        $this->get(Canvassing::requestUrl($request))->assertOk()->assertSee(['Q-008', 'Q-009', 'Other Office Supplies', 'Item and unit price']);
        Livewire::withQueryParams(['request' => $request->id])->test(Canvassing::class)
            ->callTableAction('selectSupplier', $selected)->assertNotified('Supplier selected');
        $this->assertSame($selected->id, $request->fresh()->selected_quotation_id);
        $this->assertSame($buyer->id, $request->fresh()->quotation_selected_by);
        $this->get(Canvassing::requestUrl($request))->assertOk()->assertSee('Create purchase order');
        try {
            app(PurchaseOrderService::class)->create($request, ['quotation_id' => $other->id], $buyer);
            $this->fail('An unselected supplier cannot receive the purchase order.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('quotation_id', $exception->errors());
            $this->assertDatabaseCount('procurement_orders', 0);
        }

        Livewire::withQueryParams(['screen' => 'procurement-requests'])->test(Warehousing::class)
            ->assertTableActionVisible('createOrder', $request->fresh());
        Livewire::withQueryParams(['request' => $request->id])->test(Canvassing::class)
            ->callAction(TestAction::make('createOrder')->schemaComponent('canvassingRequest', schema: 'content'))
            ->assertNotified('Purchase order created');

        $order = PurchaseOrder::query()->sole();
        $this->assertSame(PurchaseOrderStatus::Ordered, $order->status);
        $this->assertSame('1683.20', $order->total);
        $this->assertSame($selected->id, $order->procurement_quotation_id);
        $this->assertSame($supplier->id, $order->supplier_id);
        $this->assertSame('2026-12-18', $order->expected_on?->toDateString());
        $this->assertSame($buyer->id, $order->ordered_by);
        $this->assertSame(0, $paper->fresh()->on_hand);
        $this->assertDatabaseCount('payroll_stock_movements', 0);
        Livewire::withQueryParams(['screen' => 'procurement-requests'])->test(Warehousing::class)
            ->assertTableActionHidden('createOrder', $request->fresh());
        $this->get(Warehousing::requestUrl($request))->assertOk()->assertSee($order->number());

        $supplier->update(['name' => 'Renamed after ordering']);
        $this->get(route('procurement.orders.print', $order))->assertOk()
            ->assertSee([$order->number(), 'School Supply Company', '1,683.20', 'Q-008'])->assertDontSee('Renamed after ordering');

        Livewire::withQueryParams(['screen' => 'purchase-orders'])->test(Procurement::class)->assertTableActionHidden('receive', $order);
        $this->get(Procurement::orderUrl($order))->assertOk()->assertSee([$order->number(), 'Ordered items']);
        $this->actingAs($custodian);
        $this->get(Procurement::getUrl(['screen' => 'suppliers']))->assertForbidden();
        $this->get(Canvassing::requestUrl($request))->assertForbidden();
        $orderedItems = $order->lines()->pluck('id', 'item_code');
        $partial = ['reference' => 'DR-1', 'delivered_on' => '2026-12-16', 'quantities' => [$orderedItems['A4'] => 5]];
        $page = Livewire::withQueryParams(['screen' => 'purchase-orders'])->test(Procurement::class)->assertTableActionHidden('cancel', $order);
        $page->callTableAction('receive', $order, data: $partial)->assertNotified('Delivery recorded');

        $this->assertSame(PurchaseOrderStatus::PartiallyReceived, $order->fresh()->status);
        $this->assertSame(WarehouseRequestStatus::Approved, $request->fresh()->status);
        $this->assertSame(5, $paper->fresh()->on_hand);
        $this->assertSame(0, $pens->fresh()->on_hand);
        $this->assertSame(5, $order->deliveries()->sole()->lines()->sole()->movement->balance_after);

        $service = app(PurchaseOrderService::class);
        foreach ([
            [array_replace($partial, ['reference' => 'dr-1']), 'reference'],
            [array_replace($partial, ['reference' => 'DR-2', 'quantities' => [$orderedItems['A4'] => 8]]), 'quantities'],
        ] as [$invalid, $key]) {
            try {
                $service->receive($order, $invalid, $custodian);
                $this->fail('An invalid delivery must not change warehouse stock.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey($key, $exception->errors());
            }
        }

        $this->assertDatabaseCount('procurement_deliveries', 1);
        $this->assertDatabaseCount('payroll_stock_movements', 1);

        $page->callTableAction('receive', $order->fresh(), data: [
            'reference' => 'DR-2', 'delivered_on' => '2026-12-16',
            'quantities' => [$orderedItems['A4'] => 7, $orderedItems['PENS'] => 2],
        ])->assertNotified('Delivery recorded');
        $this->assertSame(PurchaseOrderStatus::Received, $order->fresh()->status);
        $this->assertSame(WarehouseRequestStatus::Received, $request->fresh()->status);
        $this->assertSame(12, $paper->fresh()->on_hand);
        $this->assertSame(2, $pens->fresh()->on_hand);
        $this->assertSame([5, 7, 2], StockMovement::query()->orderBy('id')->pluck('quantity')->all());

        $this->get(Procurement::orderUrl($order))->assertOk()->assertSee(['Delivery history', 'DR-1', 'DR-2']);
        $this->get(Procurement::getUrl(['screen' => 'deliveries']))->assertOk()->assertSee(['DR-1', 'DR-2', $order->number()]);
        $this->get(AssetInventory::getUrl(['screen' => 'stock-movements']))->assertOk()->assertSee([$order->number(), $request->number(), 'DR-2']);

        $outsider = $this->userWithRole('teacher');
        $this->actingAs($outsider)->get(Procurement::getUrl())->assertForbidden();
        $this->get(route('procurement.orders.print', $order))->assertForbidden();
    }

    public function test_cancelling_an_unreceived_order_closes_its_request_and_preserves_history(): void
    {
        $custodian = $this->userWithRole('warehouse_custodian');
        $buyer = $this->userWithRole('procurement_officer');
        $supplier = Supplier::query()->create(['code' => 'SUP', 'name' => 'Supplies', 'is_active' => true]);
        $item = InventoryItem::query()->create(['sku' => 'A4', 'name' => 'A4 paper', 'category' => 'Supplies', 'unit' => 'ream']);
        $warehouse = app(WarehouseService::class);
        $request = $warehouse->submit(WarehouseRequestType::Procurement, [
            'items' => [['inventory_item_id' => $item->id, 'quantity' => 1]],
        ], $custodian);
        $warehouse->review($request, $buyer, true);
        $service = app(PurchaseOrderService::class);
        $quotationService = app(QuotationService::class);
        $quote = $quotationService->save($request, [
            'supplier_id' => $supplier->id, 'reference' => 'Q-10', 'quoted_on' => today()->toDateString(),
            'unit_costs' => [$request->lines()->sole()->id => '10'],
        ], $buyer);
        $quotationService->select($quote, $buyer);
        $input = ['quotation_id' => $quote->id];
        try {
            $service->create($request, $input, $custodian);
            $this->fail('A custodian cannot create a purchase order.');
        } catch (AuthorizationException) {
            $this->assertDatabaseCount('procurement_orders', 0);
        }

        $order = $service->create($request, $input, $buyer);
        $this->assertFalse($warehouse->canCancel($request, $custodian));
        $this->actingAs($buyer);
        Livewire::test(Procurement::class)->callTableAction('cancel', $order, data: ['reason' => 'Supplier unavailable'])
            ->assertNotified('Purchase order cancelled');
        $this->assertSame(PurchaseOrderStatus::Cancelled, $order->fresh()->status);
        $this->assertSame(WarehouseRequestStatus::Cancelled, $request->fresh()->status);
        $this->assertSame($buyer->id, $order->fresh()->cancelled_by);
        $this->get(route('procurement.orders.print', $order))->assertOk()->assertSee(['Cancelled', 'Supplier unavailable']);
        $this->assertDatabaseCount('payroll_stock_movements', 0);
    }
}
