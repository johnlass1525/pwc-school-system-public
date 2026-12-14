<?php

namespace App\Modules\Accounting\Filament\Pages\Collections;

use App\Modules\Accounting\Services\CollectionReportService;
use App\Modules\Registrar\Models\Term;
use App\Support\Forms\YearSemesterPicker;
use BackedEnum;
use Filament\Support\Icons\Heroicon;

/** Collections > Discounts & Scholarships: scheme discounts and discount / scholarship adjustments of a semester. */
class DiscountsAndScholarships extends CollectionsPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGift;

    protected static ?int $navigationSort = 40;

    protected static ?string $navigationLabel = 'Discounts & Scholarships';

    protected static ?string $title = 'Discounts & Scholarships';

    protected static ?string $slug = 'collections/discounts';

    public function mount(): void
    {
        $this->form->fill(['term_id' => Term::current()?->id]);
    }

    protected function filterFields(): array
    {
        [$year, $semester] = YearSemesterPicker::make('term_id', YearSemesterPicker::terms());

        return [$year, $semester->live()];
    }

    protected function reportView(): string
    {
        return 'accounting::collections.discounts';
    }

    protected function printRoute(): string
    {
        return 'collection-documents.discounts';
    }

    protected function reportData(CollectionReportService $collections, array $filters): array
    {
        return $collections->discounts($filters);
    }
}
