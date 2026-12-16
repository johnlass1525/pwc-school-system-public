<?php

namespace Tests\Feature\Payroll;

use App\Models\User;
use App\Modules\Accounts\Support\PageAccess;
use App\Modules\HR\Models\Department;
use App\Modules\Payroll\Enums\SupplyReport;
use App\Modules\Payroll\Filament\Pages\SupplyReports;
use App\Modules\Payroll\Models\Asset;
use App\Modules\Payroll\Models\InventoryItem;
use Database\Seeders\InventoryProcurementSampleSeeder;
use Dom\HTMLDocument;
use Filament\Navigation\NavigationManager;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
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
            $response = $this->get(SupplyReports::getUrl(['report' => $report->value]))
                ->assertOk()->assertSee([$report->label(), $value, 'Print report', 'Export to Excel']);
            $document = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR);
            $this->assertNotNull($document->querySelector('.pwc-supply-report .fi-ta-table'));
            $this->get(route('documents.supply-report', $report->value))
                ->assertOk()->assertSee([$report->label(), $value])->assertSeeHtml('table-layout: fixed');
            $workbook = $this->workbook($report);
            $this->assertStringContainsString($value, $this->sheetText($workbook));
            $workbook->disconnectWorksheets();
        }
    }

    public function test_filters_control_results_print_and_excel(): void
    {
        $this->seed(InventoryProcurementSampleSeeder::class);
        $this->actingAs($this->userWithRole('payroll_officer'));
        foreach (range(1, 26) as $index) {
            InventoryItem::query()->create([
                'sku' => 'LOW-'.$index, 'name' => 'ZZ Test stock '.str_pad((string) $index, 2, '0', STR_PAD_LEFT),
                'category' => 'Test supplies', 'unit' => 'piece', 'reorder_level' => 1, 'is_active' => true,
            ]);
        }

        Livewire::withQueryParams(['report' => SupplyReport::Stock->value])->test(SupplyReports::class)
            ->assertSee('SAMPLE-A4')->set('data.stock', 'low')->call('applyReportFilters')
            ->assertHasNoErrors()->assertSee('SAMPLE-TONER')->assertDontSee('SAMPLE-A4')
            ->assertSee(route('documents.supply-report', ['report' => SupplyReport::Stock->value, 'stock' => 'low']))
            ->assertSee(route('documents.supply-report-excel', ['report' => SupplyReport::Stock->value, 'stock' => 'low']));

        $this->get(route('documents.supply-report', ['report' => SupplyReport::Stock->value, 'stock' => 'low']))
            ->assertOk()->assertSee(['SAMPLE-TONER', 'At or below reorder level'])->assertDontSee('SAMPLE-A4');
        $workbook = $this->workbook(SupplyReport::Stock, ['stock' => 'low']);
        $stock = $workbook->getActiveSheet();
        $this->assertStringContainsString('SAMPLE-TONER', $this->sheetText($workbook));
        $this->assertStringNotContainsString('SAMPLE-A4', $this->sheetText($workbook));
        $this->assertSame(0, $stock->getCell('F2')->getValue());
        $this->assertSame(28, $stock->getHighestDataRow());
        $this->assertSame('LOW-26', $stock->getCell('A28')->getValue());
        $workbook->disconnectWorksheets();

        Asset::query()->where('asset_tag', 'SAMPLE-ASSET-001')->update(['name' => '=1+1', 'serial_number' => '000314']);
        $workbook = $this->workbook(SupplyReport::Assets, ['status' => 'in_use']);
        $assets = $workbook->getActiveSheet();
        $this->assertSame('=1+1', $assets->getCell('B2')->getValue());
        $this->assertSame(DataType::TYPE_STRING, $assets->getCell('B2')->getDataType());
        $this->assertSame('000314', $assets->getCell('D2')->getValue());
        $this->assertSame(22500.0, $assets->getCell('J2')->getValue());
        $this->assertSame(DataType::TYPE_NUMERIC, $assets->getCell('J2')->getDataType());
        $workbook->disconnectWorksheets();

        $this->actingAs($this->userWithRole('procurement_officer'));
        $this->get(route('documents.supply-report', ['report' => SupplyReport::Deliveries->value, 'through' => today()->toDateString()]))
            ->assertOk()->assertSee('SAMPLE-DR-101');
        $this->get(route('documents.supply-report', ['report' => SupplyReport::Deliveries->value, 'through' => today()->subDay()->toDateString()]))
            ->assertOk()->assertDontSee('SAMPLE-DR-101');
        $workbook = $this->workbook(SupplyReport::Deliveries, ['through' => today()->subDay()->toDateString()]);
        $this->assertSame(1, $workbook->getActiveSheet()->getHighestDataRow());
        $workbook->disconnectWorksheets();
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
        $workbook = $this->workbook(SupplyReport::WarehouseRequests);
        $this->assertSame(1, $workbook->getActiveSheet()->getHighestDataRow());
        $workbook->disconnectWorksheets();

        $employee->update(['department_id' => Department::query()->where('code', 'SAMPLE-ICT')->sole()->id]);
        $this->get(route('documents.supply-report', $params))->assertOk()->assertSee('ICT printing supplies');
        $this->get(route('documents.supply-report', SupplyReport::Quotations->value))->assertForbidden();
        $this->get(route('documents.supply-report-excel', SupplyReport::Quotations->value))->assertForbidden();

        $this->actingAs($this->userWithRole('warehouse_custodian'));
        $this->app->forgetInstance(NavigationManager::class);
        $this->get(SupplyReports::getUrl(['report' => SupplyReport::Releases->value]))
            ->assertOk()->assertSee('SAMPLE-ISSUE-101')
            ->assertSeeHtml('data-sidebar-section="warehousing"')
            ->assertSee('Warehouse Reports');
        $this->get(route('documents.supply-report', SupplyReport::Deliveries->value))->assertOk();
        $this->get(route('documents.supply-report', SupplyReport::Quotations->value))->assertForbidden();
        $this->get(route('documents.supply-report-excel', SupplyReport::Quotations->value))->assertForbidden();

        $reportReader = User::factory()->create();
        $reportReader->givePermissionTo(['warehouse.view', PageAccess::permission(SupplyReport::WarehouseRequests->permissionKey())]);
        $this->actingAs($reportReader);
        $this->app->forgetInstance(NavigationManager::class);
        $this->get(SupplyReports::getUrl($params))
            ->assertOk()->assertSeeHtml('data-sidebar-section="warehouse-reports"')->assertSee('No matching records');
    }

    /** @param array<string, mixed> $filters */
    private function workbook(SupplyReport $report, array $filters = []): Spreadsheet
    {
        $response = $this->get(route('documents.supply-report-excel', ['report' => $report->value, ...$filters]))
            ->assertOk()->assertDownload($report->value.'-'.today()->toDateString().'.xlsx');
        $this->assertTrue($response->baseResponse->headers->hasCacheControlDirective('private'));
        $this->assertTrue($response->baseResponse->headers->hasCacheControlDirective('no-store'));
        $file = $response->baseResponse->getFile()->getPathname();
        try {
            return IOFactory::load($file);
        } finally {
            unlink($file);
        }
    }

    private function sheetText(Spreadsheet $workbook): string
    {
        return collect($workbook->getActiveSheet()->toArray(null, false, false))->flatten()->implode(' ');
    }
}
