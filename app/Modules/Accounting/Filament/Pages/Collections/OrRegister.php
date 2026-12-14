<?php

namespace App\Modules\Accounting\Filament\Pages\Collections;

use App\Modules\Accounting\Services\CollectionReportService;
use BackedEnum;
use Filament\Support\Icons\Heroicon;

/** Collections > OR Register: every OR of a period in number order, cancelled ORs, and missing OR numbers. */
class OrRegister extends CollectionsPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQueueList;

    protected static ?int $navigationSort = 30;

    protected static ?string $navigationLabel = 'OR Register';

    protected static ?string $title = 'OR Register';

    protected static ?string $slug = 'collections/or-register';

    protected function reportView(): string
    {
        return 'accounting::collections.register';
    }

    protected function printRoute(): string
    {
        return 'collection-documents.register';
    }

    protected function reportData(CollectionReportService $collections, array $filters): array
    {
        return $collections->register($filters);
    }
}
