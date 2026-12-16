<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\HR\Enums\EmploymentStatus;
use App\Modules\HR\Models\Department;
use App\Modules\HR\Models\Employee;
use App\Modules\Payroll\Enums\WarehouseRequestType;
use App\Modules\Payroll\Models\WarehouseRequest;
use App\Modules\Payroll\Services\WarehouseService;
use App\Modules\Procurement\Enums\PurchaseApprovalStage;
use App\Modules\Procurement\Models\Supplier;
use App\Modules\Procurement\Services\PurchaseApprovalService;
use App\Modules\Procurement\Services\PurchaseOrderService;
use App\Modules\Procurement\Services\QuotationService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class NonCatalogPurchaseSampleSeeder extends Seeder
{
    public function run(
        WarehouseService $warehouse, QuotationService $quotations, PurchaseApprovalService $approvals, PurchaseOrderService $orders,
    ): void {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('Non-catalog purchase samples are for local and test databases.');
        }

        $requests = DB::transaction(function () use ($warehouse, $quotations, $approvals, $orders): array {
            $requester = $this->sampleAccount('requester', 'Sample Tablet Requester');
            $requester = User::query()->lockForUpdate()->findOrFail($requester->id);
            $requester->givePermissionTo('warehouse.self_request');
            $department = Department::query()->firstOrCreate(['code' => 'SAMPLE-PURCHASE'], ['name' => 'Sample Purchasing Office']);
            $head = $this->sampleAccount('unit-head', 'Sample Tablet Unit Head');
            $supervisor = $this->sampleEmployee($head, $department, 'UNIT-HEAD', 'Unit Head');
            $this->sampleEmployee($requester, $department, 'REQUESTER', 'Requester', $supervisor);
            $buyer = $this->sampleAccount('procurement', 'Sample Tablet Procurement Officer');
            $buyer->assignRole(['procurement_officer', 'warehouse_custodian']);
            $accounting = $this->sampleAccount('accounting', 'Sample Tablet Accounting Reviewer');
            $accounting->givePermissionTo(PurchaseApprovalService::ACCOUNTING_PERMISSION);

            $suppliers = [
                Supplier::query()->firstOrCreate(['code' => 'SAMPLE-DEVICE-A'], [
                    'name' => 'Sample Aster Devices', 'email' => 'aster-devices@example.invalid', 'is_active' => true,
                ]),
                Supplier::query()->firstOrCreate(['code' => 'SAMPLE-DEVICE-B'], [
                    'name' => 'Sample Bay Technologies', 'email' => 'bay-technologies@example.invalid', 'is_active' => true,
                ]),
            ];
            $scenarios = [
                ['Office tablet', '10-inch display, 128 GB storage, Wi-Fi, protective case', PurchaseApprovalStage::Requester],
                ['Field survey tablet', '10-inch display, GPS, rugged case', PurchaseApprovalStage::UnitHead],
                ['Student services tablet', '128 GB storage, camera, Wi-Fi', PurchaseApprovalStage::Accounting],
                ['Meeting-room tablet', '10-inch display, Wi-Fi, Bluetooth keyboard', PurchaseApprovalStage::Procurement],
                ['ICT loan tablet', '128 GB storage, Wi-Fi, protective case', PurchaseApprovalStage::Approved],
            ];
            $requests = [];
            foreach ($scenarios as $index => [$item, $specifications, $target]) {
                $position = $index + 1;
                $purpose = 'Sample Tablet '.$position.' — '.$item;
                $request = WarehouseRequest::query()->where('requested_by', $requester->id)->where('purpose', $purpose)->first();
                if ($request !== null) {
                    $requests[] = $request;

                    continue;
                }

                $request = $warehouse->submit(WarehouseRequestType::Procurement, [
                    'purpose' => $purpose,
                    'items' => [['requested_item_name' => 'Sample '.$item, 'specifications' => $specifications, 'quantity' => 1, 'unit' => 'piece']],
                ], $requester, selfService: true);
                $line = $request->lines()->sole();
                $preferred = $quotations->save($request, [
                    'supplier_id' => $suppliers[0]->id, 'reference' => "SAMPLE-TAB-{$position}-A", 'quoted_on' => today()->toDateString(),
                    'valid_until' => today()->addDays(45)->toDateString(), 'delivery_days' => 5,
                    'terms' => 'Sample offer with a one-year warranty.', 'unit_costs' => [$line->id => '12950.00'],
                    'offers' => [$line->id => 'Sample Aster Tab 10. '.$specifications],
                ], $buyer);
                $quotations->save($request, [
                    'supplier_id' => $suppliers[1]->id, 'reference' => "SAMPLE-TAB-{$position}-B", 'quoted_on' => today()->toDateString(),
                    'valid_until' => today()->addDays(45)->toDateString(), 'delivery_days' => 2,
                    'terms' => 'Sample offer with a two-year warranty.', 'unit_costs' => [$line->id => '13750.00'],
                    'offers' => [$line->id => 'Sample BayPro 10. '.$specifications],
                ], $buyer);
                $approvals->share($request, $buyer);

                if ($target !== PurchaseApprovalStage::Requester) {
                    $approvals->confirm($request, $requester, $preferred->id);
                    foreach ([
                        [$head, PurchaseApprovalStage::UnitHead],
                        [$accounting, PurchaseApprovalStage::Accounting],
                        [$buyer, PurchaseApprovalStage::Procurement],
                    ] as [$reviewer, $stage]) {
                        if ($target === $stage) {
                            break;
                        }
                        $approvals->decide($request->fresh(), $reviewer, true, 'Sample approval for training.');
                    }
                }

                if ($target === PurchaseApprovalStage::Approved) {
                    $order = $orders->create($request->fresh(), ['quotation_id' => $preferred->id], $buyer);
                    $orders->receive($order, [
                        'reference' => 'SAMPLE-TAB-RECEIPT-5', 'delivered_on' => today()->toDateString(),
                        'quantities' => $order->lines()->pluck('quantity', 'id')->all(),
                    ], $buyer);
                    $release = $request->fresh()->departmentRequest;
                    $warehouse->review($release, $buyer, true);
                    $warehouse->fulfill($release->fresh(), $buyer, 'SAMPLE-TAB-ISSUE-5');
                }

                $requests[] = $request->fresh();
            }

            return $requests;
        }, attempts: 3);

        foreach ($requests as $request) {
            $order = $request->purchaseOrder?->number();
            $this->command?->info($request->number().' · '.$request->purpose.' · '.$request->progressLabel().($order ? ' · '.$order : ''));
        }
    }

    private function sampleAccount(string $key, string $name): User
    {
        $email = "sample-tablet-{$key}@example.invalid";
        $actor = User::query()->firstOrCreate(['username' => 'sample-tablet-'.$key], [
            'name' => $name, 'email' => $email, 'password' => Str::random(48), 'is_active' => false,
        ]);
        if ($actor->is_active !== false || $actor->email !== $email) {
            throw new RuntimeException('A reserved sample tablet username is already in use.');
        }

        return $actor;
    }

    private function sampleEmployee(User $actor, Department $department, string $key, string $lastName, ?Employee $supervisor = null): Employee
    {
        $employee = Employee::query()->firstOrCreate(['employee_no' => 'SAMPLE-TAB-'.$key], [
            'user_id' => $actor->id, 'department_id' => $department->id, 'supervisor_id' => $supervisor?->id,
            'first_name' => 'Sample Tablet', 'last_name' => $lastName, 'sex' => 'female',
            'employment_status' => EmploymentStatus::Regular, 'date_hired' => today(),
        ]);
        if ((int) $employee->user_id !== (int) $actor->id || (int) $employee->department_id !== (int) $department->id
            || (int) $employee->supervisor_id !== (int) $supervisor?->id) {
            throw new RuntimeException('A sample tablet employee record is already assigned to a different account or office.');
        }

        return $employee;
    }
}
