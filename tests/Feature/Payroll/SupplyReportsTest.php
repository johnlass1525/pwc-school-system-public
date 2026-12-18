<?php

namespace Tests\Feature\Payroll;

use App\Models\User;
use App\Modules\Accounts\Support\PageAccess;
use App\Modules\HR\Models\Department;
use App\Modules\Payroll\Enums\SupplyReport;
use App\Modules\Payroll\Enums\WarehouseRequestType;
use App\Modules\Payroll\Filament\Pages\SupplyReports;
use App\Modules\Payroll\Models\Asset;
use App\Modules\Payroll\Models\InventoryItem;
use App\Modules\Payroll\Models\WarehouseRequest;
use App\Modules\Procurement\Models\PurchaseDelivery;
use App\Modules\Procurement\Models\PurchaseDeliveryLine;
use Database\Seeders\InventoryProcurementSampleSeeder;
use Dom\HTMLDocument;
use Filament\Navigation\NavigationManager;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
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
            [SupplyReport::Assets, 'SAMPLE-ASSET-001', ['Acquisition cost', 'PHP', 29000.0]],
            [SupplyReport::Stock, 'SAMPLE-A4', ['Available', 'box', 3]],
            [SupplyReport::Movements, 'SAMPLE-ISSUE-101', ['Issue', 'ream', 3]],
            [SupplyReport::WarehouseRequests, 'ICT pens awaiting collection', ['Requested', 'box', 2]],
            [SupplyReport::Releases, 'SAMPLE-ISSUE-101', ['Released', 'ream', 3]],
            [SupplyReport::PurchaseRequests, 'Compare toner quotations', ['Selected quotation value', 'PHP', 1993.0]],
            [SupplyReport::Quotations, 'SAMPLE-QUO-101', ['Value of quoted offers', 'PHP', 15240.0]],
            [SupplyReport::Orders, 'Sample Aster Office Supplies', ['Purchase order value', 'PHP', 1993.0]],
            [SupplyReport::Deliveries, 'SAMPLE-DR-101', ['Delivered value', 'PHP', 1993.0]],
        ] as [$report, $value, $total]) {
            $response = $this->get(SupplyReports::getUrl(['report' => $report->value]))
                ->assertOk()->assertSee([$report->label(), $value, 'Print report', 'Export to Excel']);
            $document = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR);
            $this->assertNotNull($document->querySelector('.pwc-supply-report .fi-ta-table'));
            $print = $this->get(route('documents.supply-report', $report->value))
                ->assertOk()->assertSee([$report->label(), $value])->assertSeeHtml('table-layout: fixed');
            $printTotals = $this->htmlTotals($print->getContent());
            $this->assertSame($this->htmlTotals($response->getContent()), $printTotals);
            [$metric, $unit, $number] = $total;
            $display = $unit === 'PHP' ? '₱'.number_format($number, 2) : number_format($number);
            $this->assertContains([$metric, $unit, $display], $printTotals);
            $workbook = $this->workbook($report);
            $this->assertStringContainsString($value, $this->sheetText($workbook));
            $this->assertContainsEquals($total, $this->excelTotals($workbook));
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

        $page = Livewire::withQueryParams(['report' => SupplyReport::Stock->value])->test(SupplyReports::class)
            ->assertSee('SAMPLE-A4')->set('data.stock', 'low')->call('applyReportFilters')
            ->assertHasNoErrors()->assertSee('SAMPLE-TONER')->assertDontSee('SAMPLE-A4')
            ->assertSee(route('documents.supply-report', ['report' => SupplyReport::Stock->value, 'stock' => 'low']))
            ->assertSee(route('documents.supply-report-excel', ['report' => SupplyReport::Stock->value, 'stock' => 'low']));

        $print = $this->get(route('documents.supply-report', ['report' => SupplyReport::Stock->value, 'stock' => 'low']))
            ->assertOk()->assertSee(['SAMPLE-TONER', 'At or below reorder level'])->assertDontSee('SAMPLE-A4');
        $this->assertSame($this->htmlTotals($page->html()), $this->htmlTotals($print->getContent()));
        $this->assertContains(['Inventory items', '—', '27'], $this->htmlTotals($print->getContent()));
        $this->assertNotContains(['On hand', 'ream', '9'], $this->htmlTotals($print->getContent()));
        $workbook = $this->workbook(SupplyReport::Stock, ['stock' => 'low']);
        $stock = $workbook->getActiveSheet();
        $this->assertStringContainsString('SAMPLE-TONER', $this->sheetText($workbook));
        $this->assertStringNotContainsString('SAMPLE-A4', $this->sheetText($workbook));
        $this->assertSame(0, $stock->getCell('F2')->getValue());
        $this->assertSame('A1:J28', $stock->getAutoFilter()->getRange());
        $this->assertContains(['Inventory items', null, 27], $this->excelTotals($workbook));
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
        $this->assertContainsEquals(['Acquisition cost', 'PHP', 22500.0], $this->excelTotals($workbook));
        $workbook->disconnectWorksheets();

        $this->actingAs($this->userWithRole('procurement_officer'));
        $this->get(route('documents.supply-report', ['report' => SupplyReport::Deliveries->value, 'through' => today()->toDateString()]))
            ->assertOk()->assertSee('SAMPLE-DR-101');
        $this->get(route('documents.supply-report', ['report' => SupplyReport::Deliveries->value, 'through' => today()->subDay()->toDateString()]))
            ->assertOk()->assertDontSee('SAMPLE-DR-101');
        $workbook = $this->workbook(SupplyReport::Deliveries, ['through' => today()->subDay()->toDateString()]);
        $this->assertEquals([['Deliveries', null, 0], ['Delivered value', 'PHP', 0.0]], $this->excelTotals($workbook));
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
        $this->assertSame([['Requests', null, 0]], $this->excelTotals($workbook));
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

    public function test_delivery_totals_use_quantity_received_and_order_unit_cost(): void
    {
        $this->seed(InventoryProcurementSampleSeeder::class);
        $this->actingAs($this->userWithRole('procurement_officer'));
        PurchaseDeliveryLine::query()->whereHas('orderLine', fn ($query) => $query->where('unit', 'ream'))
            ->sole()->update(['quantity' => 3]);

        $print = $this->get(route('documents.supply-report', SupplyReport::Deliveries->value))->assertOk();
        $this->assertContains(['Delivered', 'ream', '3'], $this->htmlTotals($print->getContent()));
        $this->assertContains(['Delivered value', 'PHP', '₱854.50'], $this->htmlTotals($print->getContent()));

        $workbook = $this->workbook(SupplyReport::Deliveries);
        $this->assertContains(['Delivered value', 'PHP', 854.5], $this->excelTotals($workbook));
        $workbook->disconnectWorksheets();
    }

    public function test_monthly_summaries_use_each_activity_date_for_the_selected_month_and_year(): void
    {
        $this->travelTo('2026-12-31 23:59:59');
        $this->seed(InventoryProcurementSampleSeeder::class);
        $this->actingAs($this->userWithRole('super_admin'));

        Asset::query()->where('asset_tag', 'SAMPLE-ASSET-002')->update(['acquired_on' => '2027-01-01']);
        WarehouseRequest::query()->where('type', WarehouseRequestType::Department)
            ->where('purpose', 'Sample: ICT pens awaiting collection')->update(['created_at' => '2027-01-01 00:00:00']);
        PurchaseDelivery::query()->where('reference', 'SAMPLE-DR-101')->update(['delivered_on' => '2025-12-31']);

        $period = ['month' => 12, 'year' => 2026];
        foreach ([
            [SupplyReport::InventoryMonthly, ['Asset acquisitions', 'Acquired', 1], ['Acquisition cost', 'PHP', 22500.0]],
            [SupplyReport::WarehouseMonthly, ['Department requests', 'Requested', 1], ['Requested', 'ream', 3]],
            [SupplyReport::ProcurementMonthly, ['Deliveries', 'Delivered', 0], ['Delivered value', 'PHP', 0.0]],
        ] as [$report, $activity, $total]) {
            $url = SupplyReports::getUrl(['report' => $report->value]);
            $page = $this->get($url)->assertOk()->assertSee(['Month', 'Year', 'December 2026', $report->label()]);
            $print = $this->get(route('documents.supply-report', ['report' => $report->value, ...$period]))
                ->assertOk()->assertSee(['December 2026', $activity[0]]);
            $this->assertSame($this->htmlTotals($page->getContent()), $this->htmlTotals($print->getContent()));

            $workbook = $this->workbook($report, $period);
            $sheet = $workbook->getActiveSheet();
            $this->assertContains($activity, $sheet->rangeToArray($sheet->getAutoFilter()->getRange(), null, false, false));
            $this->assertContainsEquals($total, $this->excelTotals($workbook));
            $this->assertStringContainsString('Totals for December 2026', $this->sheetText($workbook));
            $workbook->disconnectWorksheets();
        }

        $page = Livewire::withQueryParams(['report' => SupplyReport::InventoryMonthly->value])->test(SupplyReports::class)
            ->assertSet('appliedFilters', $period)
            ->set('data.month', 1)->set('data.year', 2027)->call('applyReportFilters')->assertHasNoErrors()
            ->assertSee('January 2027');
        $this->assertContains(['Acquisition cost', 'PHP', '₱6,500.00'], $this->htmlTotals($page->html()));
        $this->getJson(route('documents.supply-report', ['report' => SupplyReport::InventoryMonthly->value, 'month' => 13, 'year' => 2026]))
            ->assertUnprocessable();
    }

    public function test_period_summaries_only_include_the_reports_the_reader_can_access(): void
    {
        $this->seed(InventoryProcurementSampleSeeder::class);
        $this->actingAs($this->userWithRole('warehouse_custodian'));
        $this->get(route('documents.supply-report', SupplyReport::ProcurementMonthly->value))
            ->assertOk()->assertSee(['Purchase orders', 'Deliveries'])->assertDontSee(['Supplier quotations', 'Value of quoted offers']);
        $workbook = $this->workbook(SupplyReport::ProcurementMonthly);
        $this->assertStringNotContainsString('Supplier quotations', $this->sheetText($workbook));
        $workbook->disconnectWorksheets();
        $this->get(route('documents.supply-report', SupplyReport::ProcurementYearly->value))
            ->assertOk()->assertSee(['Purchase orders', 'Deliveries'])->assertDontSee(['Supplier quotations', 'Value of quoted offers']);
        $this->get(route('documents.supply-report', SupplyReport::ProcurementQuarterly->value))
            ->assertOk()->assertSee(['Purchase orders', 'Deliveries'])->assertDontSee(['Supplier quotations', 'Value of quoted offers']);
        $this->get(route('documents.supply-report', SupplyReport::ProcurementSemiannual->value))
            ->assertOk()->assertSee(['Purchase orders', 'Deliveries'])->assertDontSee(['Supplier quotations', 'Value of quoted offers']);

        $staff = $this->userWithRole('teacher');
        $this->actingAs($staff)->get(route('documents.supply-report', SupplyReport::WarehouseMonthly->value))->assertForbidden();
        $this->get(route('documents.supply-report-excel', SupplyReport::WarehouseQuarterly->value))->assertForbidden();
        $this->get(route('documents.supply-report-excel', SupplyReport::WarehouseSemiannual->value))->assertForbidden();
        $this->get(route('documents.supply-report-excel', SupplyReport::WarehouseDateRange->value))->assertForbidden();
        $staff->givePermissionTo(PageAccess::permission(SupplyReport::WarehouseRequests->permissionKey()));
        $print = $this->get(route('documents.supply-report', SupplyReport::WarehouseMonthly->value))
            ->assertOk()->assertSee('Department requests')->assertDontSee('Warehouse release lines');
        $this->assertSame([], $this->htmlTotals($print->getContent()));
        $this->get(route('documents.supply-report', SupplyReport::WarehouseDateRange->value))
            ->assertOk()->assertSee('Department requests')->assertDontSee('Warehouse release lines');
    }

    public function test_yearly_summaries_include_all_months_and_totals_for_only_the_selected_year(): void
    {
        $this->travelTo('2026-12-31 23:59:59');
        $this->seed(InventoryProcurementSampleSeeder::class);
        $this->actingAs($this->userWithRole('super_admin'));

        Asset::query()->where('asset_tag', 'SAMPLE-ASSET-002')->update(['acquired_on' => '2026-01-01']);
        Asset::query()->create([
            'asset_tag' => 'NEXT-YEAR', 'name' => 'Next year asset', 'category' => 'Fixtures',
            'acquired_on' => '2027-01-01', 'acquisition_cost' => '100.00', 'status' => 'available',
        ]);
        WarehouseRequest::query()->where('type', WarehouseRequestType::Department)
            ->where('purpose', 'Sample: ICT pens awaiting collection')->update(['created_at' => '2026-01-01 00:00:00']);
        PurchaseDelivery::query()->where('reference', 'SAMPLE-DR-101')->update(['delivered_on' => '2026-01-01']);

        $period = ['year' => 2026];
        $headings = [
            'Metric', 'Unit', 'January', 'February', 'March', 'April', 'May', 'June', 'July',
            'August', 'September', 'October', 'November', 'December', 'Yearly Total',
        ];
        foreach ([
            [SupplyReport::InventoryYearly, 'Acquisition cost', 'PHP', 6500.0, 22500.0, 29000.0],
            [SupplyReport::WarehouseYearly, 'Requested', 'box', 2, 0, 2],
            [SupplyReport::ProcurementYearly, 'Delivered value', 'PHP', 1993.0, 0.0, 1993.0],
        ] as [$report, $metric, $unit, $january, $december, $total]) {
            $page = $this->get(SupplyReports::getUrl(['report' => $report->value]))->assertOk();
            $print = $this->get(route('documents.supply-report', ['report' => $report->value, ...$period]))->assertOk();
            $pageTable = $this->monthColumnHtmlTable($page->getContent());
            $printTable = $this->monthColumnHtmlTable($print->getContent());
            $this->assertSame($headings, $pageTable[0]);
            $this->assertSame($pageTable, $printTable);
            $this->assertSame([], $this->htmlTotals($print->getContent()));
            $numbers = [$january, ...array_fill(0, 10, 0), $december, $total];
            $this->assertContains([$metric, $unit, ...array_map(
                fn (int|float $number): string => number_format($number, $unit === 'PHP' ? 2 : 0), $numbers,
            )], $printTable);
            if ($report === SupplyReport::WarehouseYearly) {
                $this->assertContains(['Requested', 'ream', ...array_fill(0, 11, '0'), '3', '3'], $pageTable);
            }

            $workbook = $this->workbook($report, $period);
            $sheet = $workbook->getActiveSheet();
            $rows = $sheet->rangeToArray($sheet->getAutoFilter()->getRange(), null, false, false);
            $this->assertSame($headings, $rows[0]);
            $line = array_search($metric, array_column($rows, 0), true);
            $this->assertNotFalse($line);
            $this->assertEquals([$metric, $unit, ...$numbers], $rows[$line]);
            $this->assertSame(DataType::TYPE_NUMERIC, $sheet->getCell('O'.($line + 1))->getDataType());
            $this->assertSame('O', $sheet->getHighestDataColumn());
            $this->assertSame(count($rows), $sheet->getHighestDataRow());
            $this->assertSame('landscape', $sheet->getPageSetup()->getOrientation());
            $this->assertSame(1, $sheet->getPageSetup()->getFitToWidth());
            $workbook->disconnectWorksheets();
        }

        $page = Livewire::withQueryParams(['report' => SupplyReport::InventoryYearly->value])->test(SupplyReports::class)
            ->assertSet('appliedFilters', $period)->set('data.year', 2027)->call('applyReportFilters')->assertHasNoErrors()
            ->assertSee('Yearly Total')
            ->assertSee(route('documents.supply-report-excel', ['report' => SupplyReport::InventoryYearly->value, 'year' => 2027]));
        $this->assertContains(['Acquisition cost', 'PHP', '100.00', ...array_fill(0, 11, '0.00'), '100.00'],
            $this->monthColumnHtmlTable($page->html()));
        $this->getJson(route('documents.supply-report', ['report' => SupplyReport::InventoryYearly->value, 'year' => 9999]))
            ->assertUnprocessable();
    }

    public function test_quarterly_reports_show_only_the_selected_month_columns_and_totals(): void
    {
        $this->travelTo('2026-12-31 23:59:59');
        $this->seed(InventoryProcurementSampleSeeder::class);
        $this->actingAs($this->userWithRole('super_admin'));

        Asset::query()->where('asset_tag', 'SAMPLE-ASSET-002')->update(['acquired_on' => '2026-10-01']);
        foreach (['2026-09-30' => '100.00', '2027-01-01' => '200.00'] as $date => $cost) {
            Asset::query()->create([
                'asset_tag' => 'FIXTURE-'.$date, 'name' => 'Out-of-quarter asset', 'category' => 'Fixtures',
                'acquired_on' => $date, 'acquisition_cost' => $cost, 'status' => 'available',
            ]);
        }
        WarehouseRequest::query()->where('type', WarehouseRequestType::Department)
            ->where('purpose', 'Sample: ICT pens awaiting collection')->update(['created_at' => '2026-09-30 23:59:59']);
        PurchaseDelivery::query()->where('reference', 'SAMPLE-DR-101')->update(['delivered_on' => '2026-11-01']);

        $period = ['quarter' => 4, 'year' => 2026];
        $headers = ['Metric', 'Unit', 'October', 'November', 'December', 'Quarterly Total'];
        foreach ([
            [SupplyReport::InventoryQuarterly, ['Acquisition cost', 'PHP', '6,500.00', '0.00', '22,500.00', '29,000.00'], ['Acquisition cost', 'PHP', 6500.0, 0.0, 22500.0, 29000.0]],
            [SupplyReport::WarehouseQuarterly, ['Requested', 'ream', '0', '0', '3', '3'], ['Requested', 'ream', 0, 0, 3, 3]],
            [SupplyReport::ProcurementQuarterly, ['Delivered value', 'PHP', '0.00', '1,993.00', '0.00', '1,993.00'], ['Delivered value', 'PHP', 0.0, 1993.0, 0.0, 1993.0]],
        ] as [$report, $displayRow, $excelRow]) {
            $page = $this->get(SupplyReports::getUrl(['report' => $report->value]))->assertOk()->assertSee('Q4 2026');
            $print = $this->get(route('documents.supply-report', ['report' => $report->value, ...$period]))
                ->assertOk()->assertSee('Q4 (October–December)');
            $pageTable = $this->monthColumnHtmlTable($page->getContent());
            $this->assertSame($headers, $pageTable[0]);
            $this->assertSame($pageTable, $this->monthColumnHtmlTable($print->getContent()));
            $this->assertContains($displayRow, $pageTable);
            $document = HTMLDocument::createFromString($page->getContent(), LIBXML_NOERROR);
            $this->assertNotNull($document->querySelector('nav a[href="'.SupplyReports::getUrl(['report' => $report->value]).'"]'));

            $workbook = $this->workbook($report, $period);
            $sheet = $workbook->getActiveSheet();
            $rows = $sheet->rangeToArray($sheet->getAutoFilter()->getRange(), null, false, false);
            $this->assertSame($headers, $rows[0]);
            $line = array_search($excelRow[0], array_column($rows, 0), true);
            $this->assertNotFalse($line);
            $this->assertEquals($excelRow, $rows[$line]);
            $this->assertSame(DataType::TYPE_NUMERIC, $sheet->getCell('F'.($line + 1))->getDataType());
            $this->assertSame('F', $sheet->getHighestDataColumn());
            $this->assertSame(count($rows), $sheet->getHighestDataRow());
            $workbook->disconnectWorksheets();
        }

        $next = ['quarter' => 1, 'year' => 2027];
        $report = SupplyReport::InventoryQuarterly;
        $page = Livewire::withQueryParams(['report' => $report->value])->test(SupplyReports::class)
            ->assertSet('appliedFilters', $period)->set('data.year', 2027)->set('data.quarter', 1)
            ->call('applyReportFilters')->assertHasNoErrors()->assertSet('appliedFilters', $next)
            ->assertSee(route('documents.supply-report', ['report' => $report->value, ...$next]))
            ->assertSee(route('documents.supply-report-excel', ['report' => $report->value, ...$next]));
        $table = $this->monthColumnHtmlTable($page->html());
        $this->assertSame(['Metric', 'Unit', 'January', 'February', 'March', 'Quarterly Total'], $table[0]);
        $this->assertContains(['Acquisition cost', 'PHP', '200.00', '0.00', '0.00', '200.00'], $table);
        $this->getJson(route('documents.supply-report', ['report' => $report->value, 'quarter' => 5, 'year' => 2026]))
            ->assertUnprocessable();
    }

    public function test_semiannual_reports_use_the_selected_year_half_and_six_exported_months(): void
    {
        $this->travelTo('2026-12-31 23:59:59');
        $this->seed(InventoryProcurementSampleSeeder::class);
        $this->actingAs($this->userWithRole('super_admin'));

        Asset::query()->where('asset_tag', 'SAMPLE-ASSET-002')->update(['acquired_on' => '2026-07-01']);
        foreach (['2026-06-30' => '120.00', '2027-01-01' => '300.00'] as $date => $cost) {
            Asset::query()->create([
                'asset_tag' => 'HALF-'.$date, 'name' => 'Half boundary asset', 'category' => 'Fixtures',
                'acquired_on' => $date, 'acquisition_cost' => $cost, 'status' => 'available',
            ]);
        }
        WarehouseRequest::query()->where('type', WarehouseRequestType::Department)
            ->where('purpose', 'Sample: ICT pens awaiting collection')->update(['created_at' => '2026-06-30 23:59:59']);
        PurchaseDelivery::query()->where('reference', 'SAMPLE-DR-101')->update(['delivered_on' => '2026-08-01']);

        $period = ['half' => 2, 'year' => 2026];
        $headers = ['Metric', 'Unit', 'July', 'August', 'September', 'October', 'November', 'December', 'Half-Year Total'];
        foreach ([
            [SupplyReport::InventorySemiannual, 'Acquisition cost', 'PHP', [6500.0, 0, 0, 0, 0, 22500.0, 29000.0]],
            [SupplyReport::WarehouseSemiannual, 'Requested', 'ream', [0, 0, 0, 0, 0, 3, 3]],
            [SupplyReport::ProcurementSemiannual, 'Delivered value', 'PHP', [0, 1993.0, 0, 0, 0, 0, 1993.0]],
        ] as [$report, $metric, $unit, $values]) {
            $url = SupplyReports::getUrl(['report' => $report->value]);
            $page = $this->get($url)->assertOk()->assertSee('Second Half (July–December) 2026');
            $print = $this->get(route('documents.supply-report', ['report' => $report->value, ...$period]))
                ->assertOk()->assertSee('Second Half (July–December)');
            $table = $this->monthColumnHtmlTable($page->getContent());
            $this->assertSame($headers, $table[0]);
            $this->assertSame($table, $this->monthColumnHtmlTable($print->getContent()));
            $this->assertContains([$metric, $unit, ...array_map(
                fn (int|float $value): string => number_format($value, $unit === 'PHP' ? 2 : 0), $values,
            )], $table);
            $document = HTMLDocument::createFromString($page->getContent(), LIBXML_NOERROR);
            $this->assertNotNull($document->querySelector('nav a[href="'.$url.'"]'));

            $workbook = $this->workbook($report, $period);
            $sheet = $workbook->getActiveSheet();
            $rows = $sheet->rangeToArray($sheet->getAutoFilter()->getRange(), null, false, false);
            $this->assertSame($headers, $rows[0]);
            $line = array_search($metric, array_column($rows, 0), true);
            $this->assertNotFalse($line);
            $this->assertEquals([$metric, $unit, ...$values], $rows[$line]);
            $this->assertSame(DataType::TYPE_NUMERIC, $sheet->getCell('I'.($line + 1))->getDataType());
            $this->assertSame('I', $sheet->getHighestDataColumn());
            $workbook->disconnectWorksheets();
        }

        $report = SupplyReport::InventorySemiannual;
        $page = Livewire::withQueryParams(['report' => $report->value])->test(SupplyReports::class)
            ->assertSet('appliedFilters', $period)->set('data.half', 1)->call('applyReportFilters')->assertHasNoErrors();
        $firstHalf = $this->monthColumnHtmlTable($page->html());
        $this->assertSame(['Metric', 'Unit', 'January', 'February', 'March', 'April', 'May', 'June', 'Half-Year Total'], $firstHalf[0]);
        $this->assertContains(['Acquisition cost', 'PHP', '0.00', '0.00', '0.00', '0.00', '0.00', '120.00', '120.00'], $firstHalf);
        $next = ['half' => 1, 'year' => 2027];
        $page->set('data.year', 2027)->call('applyReportFilters')->assertHasNoErrors()->assertSet('appliedFilters', $next)
            ->assertSee(route('documents.supply-report', ['report' => $report->value, ...$next]))
            ->assertSee(route('documents.supply-report-excel', ['report' => $report->value, ...$next]));
        $this->assertContains(['Acquisition cost', 'PHP', '300.00', '0.00', '0.00', '0.00', '0.00', '0.00', '300.00'],
            $this->monthColumnHtmlTable($page->html()));
        $this->getJson(route('documents.supply-report', ['report' => $report->value, 'half' => 3, 'year' => 2026]))
            ->assertUnprocessable();
    }

    public function test_custom_date_ranges_use_both_boundaries_and_export_the_applied_months_and_totals(): void
    {
        $this->travelTo('2026-12-31 23:59:59');
        $this->seed(InventoryProcurementSampleSeeder::class);
        $this->actingAs($this->userWithRole('super_admin'));

        Asset::query()->where('asset_tag', 'SAMPLE-ASSET-002')->update(['acquired_on' => '2027-02-05']);
        foreach (['2025-12-31' => '120.00', '2026-12-30' => '300.00', '2027-02-06' => '400.00'] as $date => $cost) {
            Asset::query()->create([
                'asset_tag' => 'RANGE-'.$date, 'name' => 'Date range fixture', 'category' => 'Fixtures',
                'acquired_on' => $date, 'acquisition_cost' => $cost, 'status' => 'available',
            ]);
        }
        WarehouseRequest::query()->where('purpose', 'Sample: ICT pens awaiting collection')
            ->update(['created_at' => '2026-12-30 23:59:59']);
        PurchaseDelivery::query()->where('reference', 'SAMPLE-DR-101')->update(['delivered_on' => '2027-02-05']);

        $period = ['from' => '2026-12-31', 'through' => '2027-02-05'];
        $headers = ['Metric', 'Unit', 'Dec 2026', 'Jan 2027', 'Feb 2027', 'Range Total'];
        foreach ([
            [SupplyReport::InventoryDateRange, 'Acquisition cost', 'PHP', [22500.0, 0, 6500.0, 29000.0]],
            [SupplyReport::WarehouseDateRange, 'Requested', 'ream', [3, 0, 0, 3]],
            [SupplyReport::ProcurementDateRange, 'Delivered value', 'PHP', [0, 0, 1993.0, 1993.0]],
        ] as [$report, $metric, $unit, $values]) {
            $params = ['report' => $report->value, ...$period];
            $printUrl = route('documents.supply-report', $params);
            $excelUrl = route('documents.supply-report-excel', $params);
            $url = SupplyReports::getUrl(['report' => $report->value]);
            $this->get($url)->assertOk()->assertSee(['From', 'To', 'Dec 1, 2026 – Dec 31, 2026']);
            $page = Livewire::withQueryParams(['report' => $report->value])->test(SupplyReports::class)
                ->set('data.from', $period['from'])->set('data.through', $period['through'])
                ->call('applyReportFilters')->assertHasNoErrors()->assertSet('appliedFilters', $period)
                ->assertSee($printUrl)->assertSee($excelUrl);
            $table = $this->monthColumnHtmlTable($page->html());
            $this->assertSame($headers, $table[0]);
            $this->assertContains([$metric, $unit, ...array_map(
                fn (int|float $value): string => number_format($value, $unit === 'PHP' ? 2 : 0), $values,
            )], $table);
            $print = $this->get($printUrl)->assertOk()->assertSee(['2026-12-31', '2027-02-05']);
            $this->assertSame($table, $this->monthColumnHtmlTable($print->getContent()));

            $workbook = $this->workbook($report, $period);
            $sheet = $workbook->getActiveSheet();
            $rows = $sheet->rangeToArray($sheet->getAutoFilter()->getRange(), null, false, false);
            $this->assertSame($headers, $rows[0]);
            $line = array_search($metric, array_column($rows, 0), true);
            $this->assertNotFalse($line);
            $this->assertEquals([$metric, $unit, ...$values], $rows[$line]);
            $this->assertSame(DataType::TYPE_NUMERIC, $sheet->getCell('F'.($line + 1))->getDataType());
            $workbook->disconnectWorksheets();
        }

        $report = SupplyReport::InventoryDateRange;
        $this->getJson(route('documents.supply-report', ['report' => $report->value, 'from' => '2027-02-05', 'through' => '2026-12-31']))
            ->assertUnprocessable();
        $longPeriod = ['from' => '2025-12-31', 'through' => '2026-12-31'];
        $print = $this->get(route('documents.supply-report', ['report' => $report->value, ...$longPeriod]))->assertOk();
        $document = HTMLDocument::createFromString($print->getContent(), LIBXML_NOERROR);
        $printTables = $document->querySelectorAll('.table-container > .pwc-wide-supply-report');
        $this->assertCount(2, $printTables);
        $this->assertSame(['--month-count: 12', '--month-count: 1'], array_map(
            fn ($table): string => $table->getAttribute('style'),
            iterator_to_array($printTables),
        ));
        foreach ($printTables as $table) {
            $this->assertSame('Range Total', trim($table->querySelector('thead th:last-child')->textContent));
        }
        $tables = $this->monthColumnHtmlTable($print->getContent());
        $this->assertContains(['Acquisition cost', 'PHP', '120.00', ...array_fill(0, 11, '0.00'), '22,920.00'], $tables);
        $this->assertContains(['Metric', 'Unit', 'Dec 2026', 'Range Total'], $tables);
        $this->assertContains(['Acquisition cost', 'PHP', '22,800.00', '22,920.00'], $tables);

        $workbook = $this->workbook($report, $longPeriod);
        $this->assertSame(['Dec 2025 – Nov 2026', 'Dec 2026'], $workbook->getSheetNames());
        $this->assertEquals(120.0, $workbook->getSheet(0)->getCell('C3')->getValue());
        $this->assertEquals(22800.0, $workbook->getSheet(1)->getCell('C3')->getValue());
        $this->assertEquals(22920.0, $workbook->getSheet(1)->getCell('D3')->getValue());
        $workbook->disconnectWorksheets();
    }

    private function monthColumnHtmlTable(string $html): array
    {
        $document = HTMLDocument::createFromString($html, LIBXML_NOERROR);
        $rows = $document->querySelectorAll('.table-container > table > :is(thead, tbody) > tr, .pwc-supply-report table.fi-ta-table > :is(thead, tbody) > tr');

        return array_map(fn ($row): array => array_map(fn ($cell): string => trim($cell->textContent),
            iterator_to_array($row->querySelectorAll('th, td'))), iterator_to_array($rows));
    }

    private function htmlTotals(string $html): array
    {
        $document = HTMLDocument::createFromString($html, LIBXML_NOERROR);
        $rows = $document->querySelectorAll('.pwc-supply-report-totals tbody tr');

        return array_map(fn ($row): array => array_map(fn ($cell): string => trim($cell->textContent),
            iterator_to_array($row->querySelectorAll('th, td'))), iterator_to_array($rows));
    }

    private function excelTotals(Spreadsheet $workbook): array
    {
        $sheet = $workbook->getActiveSheet();
        [, $lastDataCell] = explode(':', $sheet->getAutoFilter()->getRange());
        [, $lastDataRow] = Coordinate::coordinateFromString($lastDataCell);
        $firstTotal = $lastDataRow + 4;

        return $sheet->rangeToArray("A{$firstTotal}:C".$sheet->getHighestDataRow(), null, false, false);
    }

    /** @param array<string, mixed> $filters */
    private function workbook(SupplyReport $report, array $filters = []): Spreadsheet
    {
        $period = $report->downloadPeriod(array_replace($report->defaultFilters(), $filters));
        $response = $this->get(route('documents.supply-report-excel', ['report' => $report->value, ...$filters]))
            ->assertOk()->assertDownload($report->value.'-'.$period.'.xlsx');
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
