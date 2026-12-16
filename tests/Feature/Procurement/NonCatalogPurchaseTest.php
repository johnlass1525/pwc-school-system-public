<?php

namespace Tests\Feature\Procurement;

use App\Models\User;
use App\Modules\HR\Models\Department;
use App\Modules\Payroll\Enums\WarehouseRequestStatus;
use App\Modules\Payroll\Enums\WarehouseRequestType;
use App\Modules\Payroll\Filament\Pages\MySupplyRequests;
use App\Modules\Payroll\Filament\Pages\Warehousing;
use App\Modules\Payroll\Models\InventoryItem;
use App\Modules\Payroll\Models\WarehouseRequest;
use App\Modules\Payroll\Services\WarehouseService;
use App\Modules\Procurement\Enums\PurchaseApprovalStage;
use App\Modules\Procurement\Filament\Pages\Canvassing;
use App\Modules\Procurement\Filament\Pages\PurchaseApprovals;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Procurement\Models\Supplier;
use App\Modules\Procurement\Services\PurchaseApprovalService;
use App\Modules\Procurement\Services\PurchaseOrderService;
use App\Modules\Procurement\Services\QuotationService;
use Database\Seeders\NonCatalogPurchaseSampleSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Feature\HR\HrTestCase;

class NonCatalogPurchaseTest extends HrTestCase
{
    public function test_sample_tablet_requests_cover_the_approval_queues_and_a_completed_release(): void
    {
        $this->seed(NonCatalogPurchaseSampleSeeder::class);
        $this->seed(NonCatalogPurchaseSampleSeeder::class);

        $samples = WarehouseRequest::query()->where('type', WarehouseRequestType::Procurement)->orderBy('id')->get();
        $this->assertSame([
            PurchaseApprovalStage::Requester, PurchaseApprovalStage::UnitHead, PurchaseApprovalStage::Accounting,
            PurchaseApprovalStage::Procurement, PurchaseApprovalStage::Approved,
        ], $samples->pluck('purchase_approval_stage')->all());
        $this->assertNull($samples[0]->selected_quotation_id);
        $this->assertNull($samples[0]->lines()->sole()->inventory_item_id);
        $this->assertSame([2, 2, 2, 2, 2], $samples->map(fn (WarehouseRequest $request): int => $request->quotations()->count())->all());
        $this->assertSame(
            ['12950.00', '13750.00'],
            $samples[0]->quotations()->orderBy('total')->get()->pluck('total')->all(),
        );
        $this->assertSame(WarehouseRequestStatus::Received, $samples[4]->status);
        $this->assertSame(WarehouseRequestStatus::Issued, $samples[4]->departmentRequest->status);
        $this->assertDatabaseCount('procurement_orders', 1);
        $this->assertDatabaseCount('payroll_stock_movements', 2);
        $this->assertSame('SAMPLE-TAB-RECEIPT-5', PurchaseOrder::query()->sole()->deliveries()->sole()->reference);

        $approvals = app(PurchaseApprovalService::class);
        foreach (['unit-head' => 1, 'accounting' => 2, 'procurement' => 3] as $role => $index) {
            $actor = User::query()->where('username', 'sample-tablet-'.$role)->sole();
            $this->assertFalse($actor->is_active);
            $this->assertSame($samples[$index]->id, $approvals->awaiting($actor)->sole()->id);
        }
        $this->assertFalse($samples[0]->requester->is_active);
    }

    public function test_procurement_can_override_pending_approvals_with_or_without_a_unit_head(): void
    {
        $this->seed(NonCatalogPurchaseSampleSeeder::class);
        [$unconfirmed, $assigned, $accountingRequest, $procurementRequest, $received] = WarehouseRequest::query()
            ->where('type', WarehouseRequestType::Procurement)->orderBy('id')->get()->all();

        $procurement = $this->userWithRole('procurement_officer');
        $head = $this->userWithRole('teacher');
        $headEmployee = $this->hire(['user_id' => $head->id, 'department_id' => $assigned->department_id]);
        $accounting = $this->userWithRole('accountant');
        $requester = $assigned->requester->employee;
        $requester->update(['supervisor_id' => $headEmployee->id]);
        $approvals = app(PurchaseApprovalService::class);

        $this->actingAs($head);
        Livewire::test(PurchaseApprovals::class)->assertCanSeeTableRecords([$assigned])
            ->assertTableActionVisible('approve', $assigned)->assertTableActionHidden('overrideApprovals', $assigned);

        try {
            $approvals->override($assigned, $accounting);
            $this->fail('Accounting cannot override approvals.');
        } catch (AuthorizationException) {
            $this->assertSame(PurchaseApprovalStage::UnitHead, $assigned->fresh()->purchase_approval_stage);
        }

        try {
            $approvals->override($unconfirmed, $procurement);
            $this->fail('An unconfirmed request cannot be approved by override.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('request', $exception->errors());
        }

        $this->actingAs($procurement);
        Livewire::test(PurchaseApprovals::class)
            ->assertCanSeeTableRecords([$assigned, $accountingRequest, $procurementRequest])
            ->assertCanNotSeeTableRecords([$unconfirmed, $received])
            ->assertTableActionHidden('approve', $assigned)->assertTableActionHidden('reject', $assigned)
            ->assertTableActionVisible('overrideApprovals', $assigned)
            ->assertTableActionHidden('overrideApprovals', $procurementRequest)
            ->callTableAction('overrideApprovals', $assigned, data: ['notes' => 'Confirmed with Procurement'])
            ->assertNotified('Purchase request approved by override');

        $event = $assigned->approvalEvents()->reorderDesc('id')->firstOrFail();
        $this->assertSame(PurchaseApprovalStage::UnitHead, $event->stage);
        $this->assertSame('Approved by override', $event->decision);
        $this->assertSame('Confirmed with Procurement', $event->notes);
        $this->assertSame($procurement->id, $event->actor_id);
        $this->assertSame($assigned->selected_quotation_id, $event->quotation_id);
        $this->assertSame($procurement->id, $assigned->fresh()->reviewed_by);

        $requester->update(['supervisor_id' => null]);
        $approvals->confirm($unconfirmed, $unconfirmed->requester, $unconfirmed->quotations()->firstOrFail()->id);
        $unassigned = $unconfirmed->refresh();
        $this->assertNull($unassigned->requester->employee->supervisor_id);
        Livewire::test(PurchaseApprovals::class)->assertCanSeeTableRecords([$unassigned])
            ->callTableAction('overrideApprovals', $unassigned)->assertNotified('Purchase request approved by override');

        $approvals->override($accountingRequest, $procurement);
        $this->assertSame(PurchaseApprovalStage::Accounting, $accountingRequest->approvalEvents()->reorderDesc('id')->firstOrFail()->stage);
        foreach ([$assigned, $unassigned, $accountingRequest] as $approvedRequest) {
            $approvedRequest->refresh();
            $this->assertSame(WarehouseRequestStatus::Approved, $approvedRequest->status);
            $this->assertSame(PurchaseApprovalStage::Approved, $approvedRequest->purchase_approval_stage);
        }

        $order = app(PurchaseOrderService::class)->create($assigned, ['quotation_id' => $assigned->selected_quotation_id], $procurement);
        $this->assertTrue($assigned->purchaseOrder()->whereKey($order->id)->exists());
    }

    public function test_procurement_can_file_a_non_catalog_purchase_for_an_employee_who_confirms_the_quote(): void
    {
        $employee = $this->userWithRole('teacher');
        $procurement = $this->userWithRole('procurement_officer');
        $department = Department::query()->create(['code' => 'ICT', 'name' => 'ICT']);
        $staffRecord = $this->hire(['user_id' => $employee->id, 'department_id' => $department->id]);

        $this->actingAs($procurement);
        Livewire::withQueryParams(['screen' => 'procurement-requests'])->test(Warehousing::class)
            ->callTableAction('fileForEmployee', data: [
                'employee_id' => $staffRecord->id, 'purpose' => 'Office tablet filed by Procurement',
                'items' => [['requested_item_name' => 'Office tablet', 'specifications' => '128 GB storage', 'quantity' => 1]],
            ])->assertNotified('Request filed for employee');

        $purchase = WarehouseRequest::query()->sole();
        $this->assertSame($employee->id, $purchase->requested_by);
        $this->assertSame($procurement->id, $purchase->submitted_by);
        $this->assertSame($department->id, $purchase->department_id);
        $this->assertSame(PurchaseApprovalStage::Canvassing, $purchase->purchase_approval_stage);

        $supplier = Supplier::query()->create(['code' => 'ST-01', 'name' => 'Sample Tablet Supplies', 'is_active' => true]);
        $quote = app(QuotationService::class)->save($purchase, [
            'supplier_id' => $supplier->id, 'reference' => 'STAFF-TAB-001', 'quoted_on' => today()->toDateString(),
            'unit_costs' => [$purchase->lines()->sole()->id => '13000.00'],
        ], $procurement);
        app(PurchaseApprovalService::class)->share($purchase, $procurement);

        $this->actingAs($employee)->get(MySupplyRequests::getUrl(panel: 'admin'))
            ->assertOk()->assertSee(['Office tablet filed by Procurement', $procurement->name, 'View quotations']);
        $this->get(MySupplyRequests::getUrl(['request' => $purchase->id], panel: 'admin'))
            ->assertOk()->assertSee(['Submitted on your behalf by', 'STAFF-TAB-001', 'Confirm supplier quotation']);
        Livewire::withQueryParams(['request' => $purchase->id])->test(MySupplyRequests::class)
            ->callAction(TestAction::make('confirmQuotation')->schemaComponent('employeeSupplyRequest', schema: 'content'), data: ['quotation_id' => $quote->id])
            ->assertNotified('Quotation confirmed');

        $purchase->refresh();
        $this->assertSame($employee->id, $purchase->quotation_selected_by);
        $this->assertSame(PurchaseApprovalStage::UnitHead, $purchase->purchase_approval_stage);
    }

    public function test_employee_confirms_a_tablet_quotation_and_all_three_approvals_precede_the_order(): void
    {
        $employee = $this->userWithRole('teacher');
        $unitHead = $this->userWithRole('teacher');
        $accounting = $this->userWithRole('accountant');
        $procurement = $this->userWithRole('procurement_officer');
        $warehouse = $this->userWithRole('warehouse_custodian');
        $department = Department::query()->create(['code' => 'ICT', 'name' => 'ICT']);
        $head = $this->hire(['user_id' => $unitHead->id, 'department_id' => $department->id]);
        $profile = $this->hire(['user_id' => $employee->id, 'department_id' => $department->id]);
        $profile->update(['supervisor_id' => $head->id]);

        $this->actingAs($employee);
        Livewire::test(MySupplyRequests::class)->callTableAction('requestPurchase', data: [
            'purpose' => 'Tablet for the ICT office',
            'items' => [
                ['requested_item_name' => 'Office tablet', 'quantity' => 1, 'unit' => 'piece', 'specifications' => 'At least 128 GB'],
                ['requested_item_name' => 'Tablet case', 'quantity' => 1, 'unit' => 'piece'],
            ],
        ])->assertNotified('Request submitted');

        $request = WarehouseRequest::query()->sole();
        $lines = $request->lines()->orderBy('id')->get();
        $this->assertSame('Office tablet', $lines[0]->displayName());
        $this->assertNull($lines[0]->inventory_item_id);
        $this->assertSame(PurchaseApprovalStage::Canvassing, $request->purchase_approval_stage);
        $this->assertDatabaseCount('payroll_inventory_items', 0);
        $requestUrl = MySupplyRequests::getUrl(['request' => $request->id]);

        $this->actingAs($procurement);
        $suppliers = collect(['Alpha Supplies', 'Bravo Supplies'])->map(fn (string $name, int $index): Supplier => Supplier::query()->create(['code' => 'SUP-'.($index + 1), 'name' => $name, 'is_active' => true]));
        $quotes = app(QuotationService::class);
        foreach ($suppliers as $i => $supplier) {
            $quotes->save($request, [
                'supplier_id' => $supplier->id, 'reference' => 'TAB-'.($i + 1), 'quoted_on' => today()->toDateString(),
                'unit_costs' => [$lines[0]->id => '12000.00', $lines[1]->id => '700.00'],
                'offers' => [$lines[0]->id => 'Tablet model '.($i + 1).' with Wi-Fi'],
            ], $procurement);
        }
        $quote = $request->quotations()->where('reference', 'TAB-2')->sole();
        $this->get(route('procurement.canvassing.print', $request))->assertOk()->assertSee(['Office tablet', 'TAB-1', 'TAB-2']);

        $this->actingAs($employee)->get($requestUrl)->assertOk()->assertDontSee('TAB-2');
        $this->actingAs($procurement);
        Livewire::withQueryParams(['request' => $request->id])->test(Canvassing::class)
            ->callAction(TestAction::make('shareQuotes')->schemaComponent('canvassingRequest', schema: 'content'))
            ->assertNotified('Quotations sent to requester');

        $this->actingAs($employee)->get($requestUrl)->assertOk()->assertSee(['Alpha Supplies', 'Bravo Supplies', '12,700.00', 'At least 128 GB', 'Tablet model 2 with Wi-Fi']);
        Livewire::withQueryParams(['request' => $request->id])->test(MySupplyRequests::class)
            ->callAction(TestAction::make('confirmQuotation')->schemaComponent('employeeSupplyRequest', schema: 'content'), data: ['quotation_id' => $quote->id])
            ->assertNotified('Quotation confirmed');
        $request->refresh();
        $this->assertSame($quote->id, $request->selected_quotation_id);
        $this->assertSame(PurchaseApprovalStage::UnitHead, $request->purchase_approval_stage);

        try {
            app(PurchaseApprovalService::class)->decide($request, $accounting, true);
            $this->fail('Accounting cannot approve before the unit head.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
        try {
            app(WarehouseService::class)->review($request, $procurement, true);
            $this->fail('The ordinary procurement action cannot bypass the approval chain.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('request', $exception->errors());
        }
        $orders = app(PurchaseOrderService::class);
        try {
            $orders->create($request, ['quotation_id' => $quote->id], $procurement);
            $this->fail('The purchase order must wait for all approvals.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('request', $exception->errors());
        }

        foreach ([
            [$unitHead, PurchaseApprovalStage::Accounting],
            [$accounting, PurchaseApprovalStage::Procurement],
            [$procurement, PurchaseApprovalStage::Approved],
        ] as [$reviewer, $next]) {
            $this->actingAs($reviewer);
            Livewire::withQueryParams([])->test(PurchaseApprovals::class)->assertCanSeeTableRecords([$request])
                ->callTableAction('approve', $request, data: ['notes' => 'Checked specifications'])->assertNotified('Purchase request approved');
            $request->refresh();
            $this->assertSame($next, $request->purchase_approval_stage);
        }

        $this->assertSame(WarehouseRequestStatus::Approved, $request->status);
        $this->assertSame([$procurement->id, $employee->id, $unitHead->id, $accounting->id, $procurement->id], $request->approvalEvents()->pluck('actor_id')->all());
        $approvals = app(PurchaseApprovalService::class);
        $approvals->returnToCanvassing($request, $procurement, 'Supplier revised the model');
        $request->refresh();
        $this->assertSame(WarehouseRequestStatus::Pending, $request->status);
        $this->assertNull($request->selected_quotation_id);
        $this->assertSame(6, $request->approvalEvents()->count());
        $approvals->share($request, $procurement);
        $approvals->confirm($request, $employee, $quote->id);
        foreach ([$unitHead, $accounting, $procurement] as $reviewer) {
            $approvals->decide($request->fresh(), $reviewer, true);
        }

        $order = $orders->create($request->fresh(), ['quotation_id' => $quote->id], $procurement);
        $this->get(route('procurement.orders.print', $order))->assertOk()->assertSee(['At least 128 GB', 'Tablet model 2 with Wi-Fi'])->assertDontSee('Tablet model 1 with Wi-Fi');
        $this->assertDatabaseCount('payroll_inventory_items', 2);
        $this->assertSame(0, InventoryItem::query()->sum('on_hand'));
        $orders->receive($order, [
            'reference' => 'DR-TABLET', 'delivered_on' => today()->toDateString(), 'quantities' => $order->lines()->pluck('quantity', 'id')->all(),
        ], $warehouse);
        $release = $request->fresh()->departmentRequest;
        $this->assertSame($employee->id, $release->requested_by);
        $this->assertSame(2, InventoryItem::query()->sum('reserved'));
        app(WarehouseService::class)->review($release, $warehouse, true);
        app(WarehouseService::class)->fulfill($release->fresh(), $warehouse);
        $this->assertSame(0, InventoryItem::query()->sum('on_hand'));
        $this->actingAs($employee)->get($requestUrl)->assertOk()->assertSee(['Purchase approval history', 'DR-TABLET', $release->number()]);
    }
}
