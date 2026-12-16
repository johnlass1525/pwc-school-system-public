<?php

namespace Tests\Feature\Procurement;

use App\Models\User;
use App\Modules\Payroll\Enums\WarehouseRequestStatus;
use App\Modules\Payroll\Enums\WarehouseRequestType;
use App\Modules\Payroll\Models\InventoryItem;
use App\Modules\Payroll\Models\WarehouseRequest;
use App\Modules\Payroll\Services\WarehouseService;
use App\Modules\Procurement\Enums\PurchaseOrderStatus;
use App\Modules\Procurement\Filament\Pages\Canvassing;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Procurement\Models\Supplier;
use App\Modules\Procurement\Services\PurchaseOrderService;
use App\Modules\Procurement\Services\QuotationService;
use Database\Seeders\InventoryProcurementSampleSeeder;
use Dom\HTMLDocument;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Feature\HR\HrTestCase;

class CanvassingTest extends HrTestCase
{
    public function test_revising_a_selected_quote_requires_confirmation_again_and_expired_quotes_cannot_be_selected(): void
    {
        $this->travelTo('2026-12-16 09:00:00');
        $buyer = $this->userWithRole('procurement_officer');
        $custodian = $this->userWithRole('warehouse_custodian');
        $supplier = Supplier::query()->create(['code' => 'SUP', 'name' => 'Example Office Supply', 'is_active' => true]);
        $item = InventoryItem::query()->create(['sku' => 'A4', 'name' => 'Bond paper', 'category' => 'Supplies', 'unit' => 'ream']);
        $warehouse = app(WarehouseService::class);
        $request = $warehouse->submit(WarehouseRequestType::Procurement, [
            'items' => [['inventory_item_id' => $item->id, 'quantity' => 12]],
        ], $custodian);
        $warehouse->review($request, $buyer, true);
        $line = $request->lines()->sole();
        $data = [
            'supplier_id' => $supplier->id, 'reference' => 'Q-100', 'quoted_on' => '2026-12-15', 'valid_until' => '2026-12-16',
            'unit_costs' => [$line->id => '120.25'],
        ];

        $quotations = app(QuotationService::class);
        $quote = $quotations->save($request, $data, $buyer);
        $quotations->select($quote, $buyer);
        $this->actingAs($buyer);
        $this->get(Canvassing::requestUrl($request))->assertOk()->assertSee('Create purchase order');

        Livewire::withQueryParams(['request' => $request->id])->test(Canvassing::class)
            ->callTableAction('editQuotation', $quote, data: array_replace($data, [
                'unit_costs' => [$line->id => '110.10'], 'terms' => 'Updated quotation',
            ]))->assertNotified('Quotation saved');
        $this->assertNull($request->fresh()->selected_quotation_id);
        $this->assertSame('1321.20', $quote->fresh()->total);
        $this->get(Canvassing::requestUrl($request))->assertOk()->assertDontSee('Create purchase order');

        try {
            app(PurchaseOrderService::class)->create($request, ['quotation_id' => $quote->id], $buyer);
            $this->fail('A revised quotation must be selected again before ordering.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('quotation_id', $exception->errors());
        }

        $this->travelTo('2026-12-17 09:00:00');
        try {
            $quotations->select($quote->fresh(), $buyer);
            $this->fail('A supplier with an expired quotation cannot be selected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('quotation', $exception->errors());
        }

        $this->assertNull($request->fresh()->selected_quotation_id);
        $this->assertDatabaseCount('procurement_orders', 0);
    }

    public function test_printing_includes_every_quote_for_the_request_and_marks_the_selected_supplier(): void
    {
        $this->seed(InventoryProcurementSampleSeeder::class);
        $requisition = PurchaseOrder::query()->sole()->requisition;
        $url = route('procurement.canvassing.print', $requisition);
        $this->actingAs($this->userWithRole('procurement_officer'));

        $this->get(Canvassing::requestUrl($requisition))->assertOk()->assertSee(['Print comparison', $url]);

        $response = $this->get($url.'?tableSearch=Aster')->assertOk()->assertSee([
            'Canvassing Quotation Comparison', $requisition->number(), 'SAMPLE-QUO-101', 'SAMPLE-QUO-102',
            'Sample A4 Bond Paper', '126.50', '131.00', '1,993.00', '2,067.00', 'Sample quotation for training',
        ])->assertDontSee('SAMPLE-QUO-201');
        $document = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR);
        $this->assertCount(2, $document->querySelectorAll('tbody tr'));
        $selected = $document->querySelector('tbody tr.selected');
        $this->assertNotNull($selected);
        $this->assertStringContainsString('Sample Aster Office Supplies', $selected->textContent);
        $this->assertStringContainsString('Selected supplier', $selected->textContent);
        $this->assertStringNotContainsString('Sample Bay Stationery', $selected->textContent);

        $open = WarehouseRequest::query()->where('type', WarehouseRequestType::Procurement)
            ->where('status', WarehouseRequestStatus::Approved)->sole();
        $this->get(route('procurement.canvassing.print', $open))->assertOk()->assertSee(['None selected', 'SAMPLE-QUO-201', 'SAMPLE-QUO-202']);

        $departmentRequest = WarehouseRequest::query()->where('type', WarehouseRequestType::Department)->firstOrFail();
        $this->get(route('procurement.canvassing.print', $departmentRequest))->assertNotFound();

        $this->actingAs($this->userWithRole('warehouse_custodian'))->get($url)->assertForbidden();
    }

    public function test_samples_include_a_completed_order_an_open_canvass_and_balanced_warehouse_stock(): void
    {
        $this->seed(InventoryProcurementSampleSeeder::class);
        $this->seed(InventoryProcurementSampleSeeder::class);

        $this->assertDatabaseCount('payroll_assets', 2);
        $this->assertDatabaseCount('payroll_inventory_items', 3);
        $this->assertDatabaseCount('warehouse_requests', 4);
        $this->assertDatabaseCount('procurement_suppliers', 2);
        $this->assertDatabaseCount('procurement_quotations', 4);
        $this->assertDatabaseCount('procurement_orders', 1);
        $this->assertDatabaseCount('procurement_deliveries', 1);

        $paper = InventoryItem::query()->where('sku', 'SAMPLE-A4')->sole();
        $pens = InventoryItem::query()->where('sku', 'SAMPLE-PENS')->sole();
        $this->assertSame(9, $paper->on_hand);
        $this->assertSame(3, $pens->availableQuantity());
        $this->assertSame(2, $pens->reserved);

        $order = PurchaseOrder::query()->sole();
        $this->assertSame(PurchaseOrderStatus::Received, $order->status);
        $this->assertSame('SAMPLE-QUO-101', $order->quotation->reference);
        $this->assertSame('SAMPLE-DR-101', $order->deliveries()->sole()->reference);

        $request = WarehouseRequest::query()->where('type', WarehouseRequestType::Procurement)->where('status', WarehouseRequestStatus::Approved)->sole();
        $this->assertCount(2, $request->quotations);
        $this->assertNull($request->selected_quotation_id);
        $this->assertFalse(User::query()->where('username', 'sample-inventory-procurement')->sole()->is_active);
    }
}
