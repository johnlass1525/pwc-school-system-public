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
use Dom\HTMLDocument;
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

        $pdfSupplier = Supplier::query()->create(['code' => 'PDF', 'name' => 'PDF Supplier', 'is_active' => true]);
        $pdfQuote = $service->save($request, array_replace($data, [
            'supplier_id' => $pdfSupplier->id, 'reference' => 'TAB-002', 'attachment' => UploadedFile::fake()->createWithContent('seller.pdf', $pdf),
        ]), $buyer);
        $supplierWithoutFile = Supplier::query()->create(['code' => 'NO-FILE', 'name' => 'Supplier Without File', 'is_active' => true]);
        $quoteWithoutFile = $service->save($request, array_replace($data, [
            'supplier_id' => $supplierWithoutFile->id, 'reference' => 'TAB-003',
        ]), $buyer);

        $this->actingAs($employee)->get($url)->assertForbidden();
        $this->get(MySupplyRequests::getUrl(['request' => $request->id]))->assertOk()->assertDontSee('Open quotation image');
        $approvals = app(PurchaseApprovalService::class);
        $approvals->share($request, $buyer);

        $facultyUrl = route('faculty.procurement.quotations.attachment', $quote, absolute: false);
        $facultyPdfUrl = route('faculty.procurement.quotations.attachment', $pdfQuote, absolute: false);
        $requestUrl = MySupplyRequests::getUrl(['request' => $request->id], panel: 'faculty');
        $this->actingAs($employee, 'faculty')->get(MySupplyRequests::getUrl(panel: 'faculty'))
            ->assertOk()->assertSee(['View quotations', $requestUrl.'#supplier-quotations']);
        $requestPage = $this->get($requestUrl)->assertOk()->assertSee(['Open quotation image', 'Open quotation PDF', 'Preview PDF']);
        $document = HTMLDocument::createFromString($requestPage->getContent(), LIBXML_NOERROR);
        $this->assertNotNull($document->querySelector('#supplier-quotations'));
        $imagePanel = $document->querySelector('#seller-quotation-'.$quote->id);
        $this->assertSame($facultyUrl, $imagePanel?->querySelector('img')?->getAttribute('src'));
        $this->assertSame($facultyUrl, $imagePanel?->querySelector('a')?->getAttribute('href'));
        $this->assertSame('_blank', $imagePanel?->querySelector('a')?->getAttribute('target'));
        $pdfPanel = $document->querySelector('#seller-quotation-'.$pdfQuote->id);
        $this->assertSame($facultyPdfUrl, $pdfPanel?->querySelector('iframe')?->getAttribute('src'));
        $this->assertSame($facultyPdfUrl, $pdfPanel?->querySelector('a')?->getAttribute('href'));
        $this->assertStringContainsString('No seller file attached', $document->querySelector('#seller-quotation-'.$quoteWithoutFile->id)?->textContent ?? '');
        $this->get($facultyUrl)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get($facultyPdfUrl)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($outsider, 'web')->get($url)->assertForbidden();

        $approvals->confirm($request, $employee, $quote->id);
        $this->actingAs($accountant, 'web')->get($url)->assertForbidden();
        $this->actingAs($unitHead, 'faculty')->get(PurchaseApprovals::getUrl(panel: 'faculty'))->assertOk()->assertSee(route('faculty.procurement.quotations.attachment', $quote));
        $this->get($facultyUrl)->assertOk();
        $approvals->decide($request->fresh(), $unitHead, true);
        $this->get($facultyUrl)->assertForbidden();
        $this->actingAs($accountant, 'web')->get($url)->assertOk();
        $this->actingAs($employee, 'web')->get(MySupplyRequests::getUrl(['request' => $request->id], panel: 'admin'))
            ->assertOk()->assertSee(['Open quotation image', route('procurement.quotations.attachment', $quote, absolute: false)]);
    }
}
