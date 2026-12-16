<?php

namespace Tests\Feature\Payroll;

use App\Models\User;
use App\Modules\Accounts\Support\PageAccess;
use App\Modules\HR\Models\Department;
use App\Modules\Payroll\Enums\WarehouseRequestStatus;
use App\Modules\Payroll\Enums\WarehouseRequestType;
use App\Modules\Payroll\Filament\Pages\MySupplyRequests;
use App\Modules\Payroll\Filament\Pages\Warehousing;
use App\Modules\Payroll\Models\InventoryItem;
use App\Modules\Payroll\Models\WarehouseRequest;
use App\Modules\Payroll\Services\StockMovementService;
use App\Modules\Payroll\Services\WarehouseService;
use App\Modules\Procurement\Models\Supplier;
use App\Modules\Procurement\Services\PurchaseOrderService;
use App\Modules\Procurement\Services\QuotationService;
use Filament\Facades\Filament;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Feature\HR\HrTestCase;

class MySupplyRequestsTest extends HrTestCase
{
    public function test_faculty_submits_requests_and_tracks_procurement_and_stock_release(): void
    {
        $teacher = $this->userWithRole('teacher');
        $buyer = $this->userWithRole('procurement_officer');
        $custodian = $this->userWithRole('warehouse_custodian');
        $ict = Department::query()->create(['code' => 'ICT', 'name' => 'ICT Department']);
        $this->hire(['user_id' => $teacher->id, 'department_id' => $ict->id]);
        $paper = $this->item('PAPER', 'Bond paper', 'ream');
        $toner = $this->item('TONER', 'Toner', 'cartridge');
        app(StockMovementService::class)->record([
            'inventory_item_id' => $paper->id, 'type' => 'receipt', 'quantity' => 12, 'moved_on' => today()->toDateString(),
        ], $custodian);

        $this->actingAs($teacher, 'faculty');
        $faculty = MySupplyRequests::getUrl(panel: 'faculty');
        $this->get($faculty)->assertOk()->assertSee(['My Supply Requests', 'Request warehouse stock', 'Request a purchase']);
        Filament::setCurrentPanel('faculty');
        Livewire::test(MySupplyRequests::class)
            ->callTableAction('requestStock', data: ['items' => [['inventory_item_id' => $paper->id, 'quantity' => 3]], 'purpose' => 'ICT printing'])
            ->assertNotified('Request submitted')
            ->callTableAction('requestPurchase', data: ['items' => [['inventory_item_id' => $toner->id, 'quantity' => 4]], 'purpose' => 'ICT toner'])
            ->assertNotified('Request submitted');

        $stock = WarehouseRequest::query()->where('type', WarehouseRequestType::Department)->where('purpose', 'ICT printing')->sole();
        $purchase = WarehouseRequest::query()->where('type', WarehouseRequestType::Procurement)->sole();
        $release = $purchase->departmentRequest;
        $this->assertSame($teacher->id, $purchase->requested_by);
        $this->assertSame($ict->id, $purchase->department_id);
        $this->assertTrue($release->waits_for_purchase);
        $this->get(MySupplyRequests::getUrl(['request' => $release->id], panel: 'faculty'))->assertOk()->assertSee('Awaiting purchase');

        $this->actingAs($buyer, 'web');
        $this->get(Warehousing::getUrl(['screen' => 'department-requests'], panel: 'admin'))
            ->assertOk()->assertSee([$stock->number(), $release->number(), 'ICT Department']);
        $this->get(Warehousing::getUrl(['screen' => 'procurement-requests'], panel: 'admin'))
            ->assertOk()->assertSee([$purchase->number(), $teacher->name, 'ICT Department']);
        Filament::setCurrentPanel('admin');
        Livewire::withQueryParams(['screen' => 'department-requests'])->test(Warehousing::class)
            ->callTableAction('approve', $stock, data: ['review_notes' => 'Ready at the warehouse'])->assertNotified('Request approved')
            ->callTableAction('fulfill', $stock->fresh(), data: ['completion_reference' => 'ISSUE-ICT'])
            ->assertNotified('Stock issued');

        $warehouse = app(WarehouseService::class);
        try {
            $warehouse->review($release, $buyer, approve: true);
            $this->fail('The warehouse release must wait for its linked purchase.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('request', $exception->errors());
        }
        $warehouse->review($purchase, $buyer, approve: true, notes: 'Approved for toner replenishment');
        $supplier = Supplier::query()->create(['code' => 'OFFICE', 'name' => 'Office Supplies', 'is_active' => true]);
        $quotes = app(QuotationService::class);
        $quote = $quotes->save($purchase, [
            'supplier_id' => $supplier->id, 'reference' => 'QUO-ICT', 'quoted_on' => today()->toDateString(),
            'unit_costs' => [$purchase->lines()->sole()->id => '1250.00'],
        ], $buyer);
        $quotes->select($quote, $buyer);
        $orders = app(PurchaseOrderService::class);
        $order = $orders->create($purchase, ['quotation_id' => $quote->id, 'expected_on' => today()->toDateString()], $buyer);
        $delivery = ['delivered_on' => today()->toDateString(), 'quantities' => [$order->lines()->sole()->id => 2]];
        $orders->receive($order, $delivery + ['reference' => 'DR-ICT-1'], $custodian);

        $this->actingAs($teacher, 'faculty');
        $this->get(MySupplyRequests::getUrl(['request' => $purchase->id], panel: 'faculty'))->assertOk()->assertSee([
            'Partially received', $order->number(), 'DR-ICT-1', 'Approved for toner replenishment', $release->number(),
        ])->assertDontSee('QUO-ICT');
        $this->get(MySupplyRequests::getUrl(['request' => $stock->id], panel: 'faculty'))
            ->assertOk()->assertSee(['Issued', 'ISSUE-ICT', 'Ready at the warehouse']);

        $orders->receive($order->fresh(), $delivery + ['reference' => 'DR-ICT-2'], $custodian);
        $this->assertSame(4, $toner->fresh()->reserved);
        $warehouse->review($release->fresh(), $buyer, approve: true);
        $warehouse->fulfill($release->fresh(), $buyer);
        $this->assertSame(0, $toner->fresh()->on_hand);
        $this->assertSame(9, $paper->fresh()->on_hand);
        $this->get(MySupplyRequests::getUrl(['request' => $release->id], panel: 'faculty'))->assertOk()->assertSee(['Issued', $purchase->number()]);
    }

    public function test_staff_can_file_on_behalf_of_an_employee_who_can_withdraw_only_their_own_requests(): void
    {
        $department = Department::query()->create(['code' => 'ICT', 'name' => 'ICT Department']);
        $employeeAccount = User::factory()->create();
        $employee = $this->hire(['user_id' => $employeeAccount->id, 'department_id' => $department->id]);
        $coworker = $this->userWithRole('teacher');
        $this->hire(['user_id' => $coworker->id, 'department_id' => $department->id]);
        $buyer = $this->userWithRole('procurement_officer');
        $item = $this->item('SUP', 'Office supplies', 'box');
        $url = MySupplyRequests::getUrl(panel: 'admin');

        $this->actingAs($employeeAccount)->get($url)->assertForbidden();
        $this->actingAs($buyer);
        $data = ['purpose' => 'New office supply request', 'items' => [['inventory_item_id' => $item->id, 'quantity' => 2]]];
        $this->get(Warehousing::getUrl(['screen' => 'procurement-requests']))->assertOk()->assertSee('File for employee');
        Livewire::withQueryParams(['screen' => 'procurement-requests'])->test(Warehousing::class)
            ->callTableAction('fileForEmployee', data: $data)->assertHasTableActionErrors(['employee_id' => 'required']);
        Livewire::withQueryParams(['screen' => 'procurement-requests'])->test(Warehousing::class)
            ->callTableAction('fileForEmployee', data: $data + ['employee_id' => $employee->id])->assertHasTableActionErrors(['employee_id']);

        $employeeAccount->givePermissionTo([PageAccess::permission(MySupplyRequests::PERMISSION), 'warehouse.self_request']);
        Livewire::withQueryParams(['screen' => 'procurement-requests'])->test(Warehousing::class)
            ->callTableAction('fileForEmployee', data: $data + ['employee_id' => $employee->id])->assertNotified('Request filed for employee');
        Livewire::withQueryParams(['screen' => 'department-requests'])->test(Warehousing::class)
            ->callTableAction('fileForEmployee', data: [
                'employee_id' => $employee->id, 'purpose' => 'Collect office supplies',
                'items' => [['inventory_item_id' => $item->id, 'quantity' => 1]],
            ])->assertNotified('Request filed for employee');

        $purchase = WarehouseRequest::query()->where('type', WarehouseRequestType::Procurement)->sole();
        $this->assertSame($employeeAccount->id, $purchase->requested_by);
        $this->assertSame($buyer->id, $purchase->submitted_by);
        $this->assertSame($employee->department_id, $purchase->department_id);
        $this->actingAs($coworker)->get($url)->assertOk()->assertDontSee('New office supply request');
        $this->get(MySupplyRequests::getUrl(['request' => $purchase->id], panel: 'admin'))->assertNotFound();

        $this->actingAs($employeeAccount)->get($url)->assertOk()->assertSee(['New office supply request', 'Collect office supplies', $buyer->name]);
        $this->get(MySupplyRequests::getUrl(['request' => $purchase->id], panel: 'admin'))
            ->assertOk()->assertSee(['Submitted on your behalf by', $buyer->name, 'New office supply request']);
        Livewire::withQueryParams([])->test(MySupplyRequests::class)->callTableAction('withdraw', $purchase)->assertNotified('Request withdrawn');
        $this->assertSame(WarehouseRequestStatus::Cancelled, $purchase->fresh()->status);
        $this->assertSame(WarehouseRequestStatus::Cancelled, $purchase->departmentRequest->status);
        $this->get(Warehousing::getUrl(['screen' => 'procurement-requests'], panel: 'admin'))->assertForbidden();
    }

    private function item(string $sku, string $name, string $unit): InventoryItem
    {
        return InventoryItem::query()->create(['sku' => $sku, 'name' => $name, 'category' => 'Supplies', 'unit' => $unit]);
    }
}
