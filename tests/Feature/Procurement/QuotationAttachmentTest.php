<?php

namespace Tests\Feature\Procurement;

use App\Modules\HR\Models\Department;
use App\Modules\Payroll\Enums\WarehouseRequestType;
use App\Modules\Payroll\Filament\Pages\MySupplyRequests;
use App\Modules\Payroll\Services\WarehouseService;
use App\Modules\Procurement\Filament\Pages\Canvassing;
use App\Modules\Procurement\Filament\Pages\PurchaseApprovals;
use App\Modules\Procurement\Models\Supplier;
use App\Modules\Procurement\Services\PurchaseApprovalService;
use App\Modules\Procurement\Services\QuotationService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Feature\HR\HrTestCase;

class QuotationAttachmentTest extends HrTestCase
{
    public function test_seller_documents_open_only_for_procurement_the_requester_and_the_assigned_approver(): void
    {
        $disk = Storage::fake('local');
        $buyer = $this->userWithRole('procurement_officer');
        $employee = $this->userWithRole('teacher');
        $unitHead = $this->userWithRole('teacher');
        $accountant = $this->userWithRole('accountant');
        $outsider = $this->userWithRole('teacher');
        $department = Department::query()->create(['code' => 'ICT', 'name' => 'ICT']);
        $head = $this->hire(['user_id' => $unitHead->id, 'department_id' => $department->id]);
        $this->hire(['user_id' => $employee->id, 'department_id' => $department->id, 'supervisor_id' => $head->id]);
        $this->hire(['user_id' => $outsider->id, 'department_id' => $department->id]);
        $request = app(WarehouseService::class)->submit(WarehouseRequestType::Procurement, [
            'items' => [['requested_item_name' => 'Office tablet', 'quantity' => 1, 'unit' => 'piece']],
        ], $employee, selfService: true);

        $supplier = Supplier::query()->create(['code' => 'OFFICE', 'name' => 'Office Supplies', 'is_active' => true]);
        $data = [
            'supplier_id' => $supplier->id, 'reference' => 'TAB-001', 'quoted_on' => today()->toDateString(),
            'unit_costs' => [$request->lines()->sole()->id => '13000.00'],
        ];
        $pdf = "%PDF-1.7\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF";

        $this->actingAs($buyer);
        Livewire::withQueryParams(['request' => $request->id])->test(Canvassing::class)
            ->callTableAction('addQuotation', data: $data + ['attachment' => UploadedFile::fake()->createWithContent('seller.pdf', $pdf)])
            ->assertNotified('Quotation saved');

        $quote = $request->quotations()->sole();
        $oldPath = $quote->attachment_path;
        $disk->assertExists($oldPath);
        $this->assertSame($pdf, $disk->get($oldPath));
        $url = route('procurement.quotations.attachment', $quote);
        $this->get(Canvassing::requestUrl($request))->assertOk()->assertSee(['View seller quotation', $url]);
        $response = $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'inline; filename=quotation-tab-001.pdf');
        $this->assertTrue($response->headers->hasCacheControlDirective('private'));
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));

        $service = app(QuotationService::class);
        try {
            $service->save($request, $data + ['attachment' => UploadedFile::fake()->createWithContent('seller.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>')], $buyer, $quote);
            $this->fail('Only supported PDF and image files should be accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('attachment', $exception->errors());
        }
        $this->assertSame($oldPath, $quote->fresh()->attachment_path);

        $image = UploadedFile::fake()->image('seller-quote.png', 80, 100);
        $replacement = $service->save($request, $data + ['attachment' => $image], $buyer, $quote);
        $disk->assertMissing($oldPath);
        $disk->assertExists($replacement->attachment_path);
        $this->assertSame($image->getContent(), $disk->get($replacement->attachment_path));
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png');

        $this->actingAs($employee)->get($url)->assertForbidden();
        $approvals = app(PurchaseApprovalService::class);
        $approvals->share($request, $buyer);

        $facultyUrl = route('faculty.procurement.quotations.attachment', $quote);
        $this->actingAs($employee, 'faculty')
            ->get(MySupplyRequests::getUrl(['request' => $request->id], panel: 'faculty'))
            ->assertOk()->assertSee(['View seller quotation', $facultyUrl]);
        $this->get($facultyUrl)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->actingAs($outsider, 'web')->get($url)->assertForbidden();

        $approvals->confirm($request, $employee, $quote->id);
        $this->actingAs($accountant, 'web')->get($url)->assertForbidden();
        $this->actingAs($unitHead, 'faculty')->get(PurchaseApprovals::getUrl(panel: 'faculty'))->assertOk()->assertSee($facultyUrl);
        $this->get($facultyUrl)->assertOk();
        $approvals->decide($request->fresh(), $unitHead, true);
        $this->get($facultyUrl)->assertForbidden();
        $this->actingAs($accountant, 'web')->get($url)->assertOk();
    }
}
