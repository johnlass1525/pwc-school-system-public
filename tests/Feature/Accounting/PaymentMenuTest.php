<?php

namespace Tests\Feature\Accounting;

use App\Modules\Accounting\Filament\Pages\Payment;
use App\Modules\Accounting\Filament\Resources\Payments\PaymentResource;
use Tests\Feature\Registrar\RegistrarTestCase;

/** Fees & Assessment > Payment is a menu with its pages under it, like the old system's PAYMENT tree. */
class PaymentMenuTest extends RegistrarTestCase
{
    /** @return array<int, string> the sidebar's item labels, in order */
    private function sidebarLabels(string $html): array
    {
        preg_match_all('/class="fi-sidebar-item-label"[^>]*>\s*(.*?)\s*<\/span>/s', $html, $m);

        return array_map(fn (string $label) => html_entity_decode($label), $m[1]);
    }

    /** @return array<int, string> labels from "Payment" up to the next top-level item of Fees & Assessment */
    private function paymentMenu(array $labels): array
    {
        $start = array_search('Payment', $labels, true);
        $this->assertNotFalse($start, 'No Payment menu in the sidebar.');

        return array_values(array_slice($labels, $start + 1, array_search('Promissory notes', $labels, true) - $start - 1));
    }

    public function test_payment_menu_lists_its_pages_in_the_old_system_order(): void
    {
        $this->actingAs($this->userWithRole('super_admin'));

        $labels = $this->sidebarLabels($this->get(Payment::getUrl())->assertOk()->getContent());

        $this->assertSame([
            'Assessed Fees (Enrollment)', 'Installment Fees', 'Check Payment Mgmt', 'Credit Card/E-Pay Mgmt', 'Other School Fees', 'Fee Adjustments',
            'Modifications', 'Cancel OR', 'Re-print OR', 'Re-print Student Assessment',
        ], $this->paymentMenu($labels));
        $this->assertNotContains('Official receipts', $labels);
        $this->assertNotContains('Payment modification', $labels);
        $this->assertContains('Assessment', $labels);
    }

    public function test_payment_is_a_dropdown_like_edtr_without_tree_dots(): void
    {
        $this->actingAs($this->userWithRole('super_admin'));

        $html = $this->get(Payment::getUrl())->assertOk()->getContent();

        // One <details> dropdown carrying the Payment pages, open while one of them is shown.
        $this->assertSame(1, preg_match('/<details[^>]*pwc-sidebar-section[^>]*\sopen[^>]*>(.*?)<\/details>/s', $html, $section));
        $this->assertStringContainsString('Assessed Fees (Enrollment)', $section[1]);
        $this->assertStringContainsString('Re-print Student Assessment', $section[1]);
        $this->assertStringNotContainsString('fi-sidebar-item-grouped-border', $section[1]);

        // Closed on a page outside it.
        $closed = $this->get(\App\Modules\Accounting\Filament\Pages\StudentLedger::getUrl())->assertOk()->getContent();
        $this->assertSame(1, preg_match('/<details[^>]*pwc-sidebar-section[^>]*>\s*<summary[^>]*aria-label="Payment"/s', $closed, $tag));
        $this->assertStringNotContainsString(' open', explode('>', $tag[0])[0]);
    }

    public function test_menu_links_open_the_receipts_list_filtered(): void
    {
        $this->actingAs($this->userWithRole('super_admin'));

        $this->get(PaymentResource::getUrl('index', ['filters' => ['method' => ['value' => 'check']]]))->assertOk();
        $this->get(PaymentResource::getUrl('index', ['filters' => ['status' => ['value' => 'valid']]]))->assertOk();
    }

    public function test_cashier_sees_only_the_payment_pages_they_may_use(): void
    {
        $this->actingAs($this->userWithRole('cashier'));

        $labels = $this->sidebarLabels($this->get(Payment::getUrl())->assertOk()->getContent());

        $this->assertSame([
            'Assessed Fees (Enrollment)', 'Installment Fees', 'Check Payment Mgmt', 'Credit Card/E-Pay Mgmt', 'Other School Fees', 'Re-print OR', 'Re-print Student Assessment',
        ], $this->paymentMenu($labels));
    }
}
