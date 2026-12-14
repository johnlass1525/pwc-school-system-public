<?php

namespace App\Modules\Accounting\Filament\Pages\Collections;

use App\Modules\Accounting\Services\CollectionReportService;
use BackedEnum;
use Filament\Support\Icons\Heroicon;

/**
 * Collections > Collections by Fee Type: payments on account and downpayments per department, and each
 * non-tuition fee sold (books, uniforms, ID...), for a period.
 */
class CollectionsByFeeType extends CollectionsPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected static ?int $navigationSort = 20;

    protected static ?string $navigationLabel = 'Collections by Fee Type';

    protected static ?string $title = 'Collections by Fee Type';

    protected static ?string $slug = 'collections/by-fee-type';

    protected function reportView(): string
    {
        return 'accounting::collections.fee-types';
    }

    protected function printRoute(): string
    {
        return 'collection-documents.fee-types';
    }

    protected function reportData(CollectionReportService $collections, array $filters): array
    {
        return $collections->byFeeType($filters);
    }
}
