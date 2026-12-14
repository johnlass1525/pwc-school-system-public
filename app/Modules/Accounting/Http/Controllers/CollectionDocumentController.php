<?php

namespace App\Modules\Accounting\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Accounting\Filament\Pages\Collections\CollectionsByFeeType;
use App\Modules\Accounting\Filament\Pages\Collections\CollectionSummary;
use App\Modules\Accounting\Filament\Pages\Collections\DiscountsAndScholarships;
use App\Modules\Accounting\Filament\Pages\Collections\OrRegister;
use App\Modules\Accounting\Services\CollectionReportService;
use App\Modules\Registrar\Services\DocumentService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

/** Collections printouts: collection summary, by fee type, OR register, discounts and scholarships. */
class CollectionDocumentController extends Controller
{
    public function __construct(private DocumentService $documents, private CollectionReportService $collections) {}

    public function summary(): Response
    {
        abort_unless(CollectionSummary::canAccess(), 403);
        $filters = $this->filters();

        return $this->pdf('summary', [...$this->collections->summary($filters), ...$this->heading($filters)], 'landscape')
            ->stream("collection-summary-{$filters['from']}-{$filters['to']}.pdf");
    }

    public function feeTypes(): Response
    {
        abort_unless(CollectionsByFeeType::canAccess(), 403);
        $filters = $this->filters();

        return $this->pdf('fee-types', [...$this->collections->byFeeType($filters), ...$this->heading($filters)])
            ->stream("collections-by-fee-type-{$filters['from']}-{$filters['to']}.pdf");
    }

    public function register(): Response
    {
        abort_unless(OrRegister::canAccess(), 403);
        $filters = $this->filters();

        return $this->pdf('register', [...$this->collections->register($filters), ...$this->heading($filters)], 'landscape')
            ->stream("or-register-{$filters['from']}-{$filters['to']}.pdf");
    }

    public function discounts(): Response
    {
        abort_unless(DiscountsAndScholarships::canAccess(), 403);

        return $this->pdf('discounts', $this->collections->discounts($this->filters()))->stream('discounts-and-scholarships.pdf');
    }

    /** @return array<string, mixed> */
    private function filters(): array
    {
        return CollectionReportService::filtersFrom(request()->query());
    }

    /** @return array{period: string, cashierName: ?string} */
    private function heading(array $filters): array
    {
        $from = Carbon::parse($filters['from'])->format('F j, Y');
        $to = Carbon::parse($filters['to'])->format('F j, Y');

        return [
            'period' => $from === $to ? $from : "{$from} to {$to}",
            'cashierName' => isset($filters['cashier_id']) ? User::query()->whereKey($filters['cashier_id'])->value('name') : null,
        ];
    }

    /** @param  array<string, mixed>  $data */
    private function pdf(string $view, array $data, string $orientation = 'portrait'): \Barryvdh\DomPDF\PDF
    {
        return Pdf::loadView("accounting::pdf.collections.{$view}", [...$data, 'school' => $this->documents->school()])
            ->setOption('isFontSubsettingEnabled', true)
            ->setPaper(config('school.paper', 'letter'), $orientation);
    }
}
