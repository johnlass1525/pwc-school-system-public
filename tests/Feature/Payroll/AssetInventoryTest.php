<?php

namespace Tests\Feature\Payroll;

use App\Models\User;
use App\Modules\Payroll\Enums\AssetStatus;
use App\Modules\Payroll\Filament\Pages\AssetInventory;
use App\Modules\Payroll\Models\Asset;
use App\Modules\Payroll\Models\InventoryItem;
use App\Modules\Payroll\Models\StockMovement;
use App\Modules\Registrar\Models\Room;
use Dom\HTMLDocument;
use Livewire\Livewire;
use Tests\Feature\HR\HrTestCase;

class AssetInventoryTest extends HrTestCase
{
    public function test_asset_inventory_has_its_own_menu_below_payroll(): void
    {
        $this->actingAs($this->userWithRole('payroll_officer'));
        $response = $this->get(AssetInventory::getUrl())->assertOk();
        $document = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR);
        $menu = $document->querySelector('[data-group-label="Asset & Inventory"]');
        $this->assertNotNull($menu);
        $this->assertSame('Payroll', $menu->previousElementSibling?->getAttribute('data-group-label'));
        $this->assertNull($document->querySelector('[data-group-label="Payroll"] a[href="'.AssetInventory::getUrl(['screen' => 'asset-register']).'"]'));

        $links = $document->querySelectorAll('[data-group-label="Asset & Inventory"] > ul > li > a');
        $this->assertCount(3, $links);
        foreach (array_values(AssetInventory::SCREENS) as $index => $label) {
            $link = $links->item($index);
            $this->assertSame($label, trim($link->textContent));
            $this->get($link->getAttribute('href'))->assertOk()->assertSee($label);
        }
    }

    public function test_asset_register_records_the_location_custodian_and_status(): void
    {
        $this->actingAs($this->userWithRole('payroll_officer'));
        $employee = $this->hire();
        $room = Room::query()->create(['building' => 'Main', 'code' => 'LAB-1', 'type' => 'computer_laboratory']);
        $data = [
            'asset_tag' => 'PWC-001', 'name' => 'Lab projector', 'category' => 'Equipment', 'serial_number' => 'PJ-42',
            'acquired_on' => '2026-11-01', 'acquisition_cost' => '12345.67', 'status' => AssetStatus::InUse->value,
            'condition' => 'good', 'room_id' => $room->id, 'custodian_id' => $employee->id,
        ];

        $page = Livewire::test(AssetInventory::class)->callTableAction('create', data: $data)->assertHasNoTableActionErrors();
        $asset = Asset::query()->sole();
        $this->assertSame('12345.67', $asset->acquisition_cost);
        $this->assertTrue($asset->room->is($room));
        $this->assertTrue($asset->custodian->is($employee));
        $page->callTableAction('create', data: $data)->assertHasTableActionErrors(['asset_tag' => 'unique'])->call('unmountAction');
        $page->callTableAction('edit', $asset, data: ['status' => AssetStatus::Retired->value])->assertHasNoTableActionErrors();
        $this->assertSame(AssetStatus::Retired, $asset->fresh()->status);
        $this->assertDatabaseCount('payroll_assets', 1);
    }

    public function test_receipts_issues_and_corrections_update_on_hand_and_keep_history(): void
    {
        $this->travelTo('2026-12-15 09:00:00');
        $user = $this->userWithRole('payroll_officer');
        $this->actingAs($user);
        $items = Livewire::withQueryParams(['screen' => 'inventory-items'])->test(AssetInventory::class)
            ->callTableAction('create', data: [
                'sku' => 'SUP-001', 'name' => 'Copy paper', 'category' => 'Supplies', 'unit' => 'ream', 'reorder_level' => 6,
            ])->assertHasNoTableActionErrors();
        $item = InventoryItem::query()->sole();
        $this->assertSame(0, $item->on_hand);

        $form = ['inventory_item_id' => $item->id, 'moved_on' => '2026-12-15'];
        $movements = Livewire::withQueryParams(['screen' => 'stock-movements'])->test(AssetInventory::class);
        $movements->callTableAction('create', data: $form + ['type' => 'receipt', 'quantity' => 10, 'reference' => 'DR001'])
            ->assertHasNoTableActionErrors();
        $movements->callTableAction('create', data: $form + ['type' => 'issue', 'quantity' => 4])
            ->assertHasNoTableActionErrors();
        $movements->callTableAction('create', data: $form + ['type' => 'adjustment_in', 'quantity' => 1])
            ->assertHasTableActionErrors(['notes'])->call('unmountAction');
        $movements->callTableAction('create', data: $form + ['type' => 'adjustment_out', 'quantity' => 1, 'notes' => 'Physical count'])
            ->assertHasNoTableActionErrors();
        $movements->callTableAction('create', data: $form + ['type' => 'issue', 'quantity' => 6])
            ->assertHasTableActionErrors(['quantity']);

        $this->assertSame(5, $item->fresh()->on_hand);
        $this->assertSame([10, 6, 5], StockMovement::query()->orderBy('id')->pluck('balance_after')->all());
        $this->assertSame($user->id, StockMovement::query()->firstOrFail()->recorded_by);

        $other = InventoryItem::query()->create(['sku' => 'SUP-002', 'name' => 'Printer toner', 'category' => 'Supplies', 'unit' => 'box']);
        $movements->call('unmountAction')->callTableAction('create', data: [
            ...$form, 'inventory_item_id' => $other->id, 'type' => 'receipt', 'quantity' => 10, 'reference' => 'DR002',
        ])->assertHasNoTableActionErrors();
        $items->filterTable('low_stock')->assertCanSeeTableRecords([$item])->assertCanNotSeeTableRecords([$other]);

        $this->get(AssetInventory::getUrl([
            'screen' => 'stock-movements', 'filters' => ['inventory_item_id' => ['value' => $item->id]],
        ]))->assertOk()->assertSee(['DR001', 'Decrease adjustment', 'Copy paper'])->assertDontSee('DR002');
    }

    public function test_inventory_page_access_can_be_view_only_and_delegated_per_page(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo(['payroll.view', 'page.'.AssetInventory::permissionKey('inventory-items')]);
        $this->actingAs($user);
        $item = InventoryItem::query()->create(['sku' => 'VIEW-001', 'name' => 'Toner', 'category' => 'Supplies', 'unit' => 'box']);

        $this->get(AssetInventory::getUrl())->assertForbidden();
        $this->get(AssetInventory::getUrl(['screen' => 'stock-movements']))->assertForbidden();
        $this->get(AssetInventory::getUrl(['screen' => 'inventory-items']))->assertOk()
            ->assertSee(['VIEW-001', 'Asset & Inventory'])->assertDontSee(['Add item', 'Stock history']);
        Livewire::withQueryParams(['screen' => 'inventory-items'])->test(AssetInventory::class)
            ->assertTableActionHidden('create')->assertTableActionHidden('edit', $item);
    }
}
