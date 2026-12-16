<?php

namespace Tests\Feature\Payroll;

use App\Models\User;
use App\Modules\Accounts\Support\PageAccess;
use App\Modules\HR\Models\Department;
use App\Modules\Payroll\Enums\SupplyReport;
use App\Modules\Payroll\Filament\Pages\SupplyReports;
use Database\Seeders\InventoryProcurementSampleSeeder;
use Filament\Navigation\NavigationManager;
use Livewire\Livewire;
use Tests\Feature\HR\HrTestCase;

class SupplyReportsTest extends HrTestCase
{
    public function test_reports_use_inventory_warehouse_and_procurement_records(): void
    {
        $this->seed(InventoryProcurementSampleSeeder::class);
        $this->actingAs($this->userWithRole('super_admin'));

        foreach ([
            [SupplyReport::Assets, 'SAMPLE-ASSET-001'],
            [SupplyReport::Stock, 'SAMPLE-A4'],
            [SupplyReport::Movements, 'SAMPLE-ISSUE-101'],
            [SupplyReport::WarehouseRequests, 'ICT pens awaiting collection'],
            [SupplyReport::Releases, 'SAMPLE-ISSUE-101'],
            [SupplyReport::PurchaseRequests, 'Compare toner quotations'],
            [SupplyReport::Quotations, 'SAMPLE-QUO-101'],
            [SupplyReport::Orders, 'Sample Aster Office Supplies'],
            [SupplyReport::Deliveries, 'SAMPLE-DR-101'],
        ] as [$report, $value]) {
            $this->get(SupplyReports::getUrl(['report' => $report->value]))
                ->assertOk()->assertSee([$report->label(), $value, 'Print report']);
            $this->get(route('documents.supply-report', $report->value))
                ->assertOk()->assertSee([$report->label(), $value]);
        }
    }

    public function test_filters_control_both_results_and_the_print_link(): void
    {
        $this->seed(InventoryProcurementSampleSeeder::class);
        $this->actingAs($this->userWithRole('payroll_officer'));

        Livewire::withQueryParams(['report' => SupplyReport::Stock->value])->test(SupplyReports::class)
            ->assertSee('SAMPLE-A4')->set('data.stock', 'low')->call('applyReportFilters')
            ->assertHasNoErrors()->assertSee('SAMPLE-TONER')->assertDontSee('SAMPLE-A4')
            ->assertSee(route('documents.supply-report', ['report' => SupplyReport::Stock->value, 'stock' => 'low']));

        $this->get(route('documents.supply-report', ['report' => SupplyReport::Stock->value, 'stock' => 'low']))
            ->assertOk()->assertSee(['SAMPLE-TONER', 'At or below reorder level'])->assertDontSee('SAMPLE-A4');

        $this->actingAs($this->userWithRole('procurement_officer'));
        $this->get(route('documents.supply-report', ['report' => SupplyReport::Deliveries->value, 'through' => today()->toDateString()]))
            ->assertOk()->assertSee('SAMPLE-DR-101');
        $this->get(route('documents.supply-report', ['report' => SupplyReport::Deliveries->value, 'through' => today()->subDay()->toDateString()]))
            ->assertOk()->assertDontSee('SAMPLE-DR-101');
    }

    public function test_report_permissions_and_warehouse_department_scope_apply_to_screen_and_print(): void
    {
        $this->seed(InventoryProcurementSampleSeeder::class);
        $staff = $this->userWithRole('teacher');
        $department = Department::query()->create(['code' => 'OTHER', 'name' => 'Other office']);
        $employee = $this->hire(['user_id' => $staff->id, 'department_id' => $department->id]);
        $params = ['report' => SupplyReport::WarehouseRequests->value];

        $this->actingAs($staff)->get(route('documents.supply-report', $params))->assertForbidden();
        $staff->givePermissionTo(PageAccess::permission(SupplyReport::WarehouseRequests->permissionKey()));
        $this->app->forgetInstance(NavigationManager::class);
        $this->get(SupplyReports::getUrl($params))->assertOk()->assertSee('No matching records')->assertDontSee('ICT printing supplies');
        $this->get(route('documents.supply-report', $params))->assertOk()->assertDontSee('ICT printing supplies');

        $employee->update(['department_id' => Department::query()->where('code', 'SAMPLE-ICT')->sole()->id]);
        $this->get(route('documents.supply-report', $params))->assertOk()->assertSee('ICT printing supplies');
        $this->get(route('documents.supply-report', SupplyReport::Quotations->value))->assertForbidden();

        $this->actingAs($this->userWithRole('warehouse_custodian'));
        $this->app->forgetInstance(NavigationManager::class);
        $this->get(SupplyReports::getUrl(['report' => SupplyReport::Releases->value]))
            ->assertOk()->assertSee('SAMPLE-ISSUE-101')
            ->assertSeeHtml('data-sidebar-section="warehousing"')
            ->assertSee('Warehouse Reports');
        $this->get(route('documents.supply-report', SupplyReport::Deliveries->value))->assertOk();
        $this->get(route('documents.supply-report', SupplyReport::Quotations->value))->assertForbidden();

        $reportReader = User::factory()->create();
        $reportReader->givePermissionTo(['warehouse.view', PageAccess::permission(SupplyReport::WarehouseRequests->permissionKey())]);
        $this->actingAs($reportReader);
        $this->app->forgetInstance(NavigationManager::class);
        $this->get(SupplyReports::getUrl($params))
            ->assertOk()->assertSeeHtml('data-sidebar-section="warehouse-reports"')->assertSee('No matching records');
    }
}
