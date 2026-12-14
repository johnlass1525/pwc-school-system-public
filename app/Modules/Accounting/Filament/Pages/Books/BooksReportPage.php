<?php

namespace App\Modules\Accounting\Filament\Pages\Books;

use App\Modules\Accounting\Services\FinancialReportService;
use App\Modules\Accounts\Support\PageAccess;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * A report of the Accounting menu: filters on top (statePath data), then the report view with a Print button
 * (the PDF of the same filters, in a new tab). Needs its page access and books.view.
 */
abstract class BooksReportPage extends Page
{
    protected static string|UnitEnum|null $navigationGroup = 'Accounting';

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class) && (bool) auth()->user()?->can('books.view');
    }

    /** The blade view of the report and its data. */
    abstract protected function reportView(): string;

    /** @return array<string, mixed> */
    abstract protected function reportData(FinancialReportService $reports): array;

    /** The PDF of the report for the chosen filters (BooksDocumentController), or null while they are incomplete. */
    abstract protected function printUrl(): ?string;

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedSchema::make('form'),
            Actions::make([
                Action::make('print')->label('Print')->icon(Heroicon::OutlinedPrinter)->color('gray')
                    ->url(fn (): ?string => $this->printUrl(), shouldOpenInNewTab: true)
                    ->disabled(fn (): bool => $this->printUrl() === null),
            ])->alignEnd(),
            View::make($this->reportView())->viewData(fn () => [
                'school' => config('app.name'),
                ...$this->reportData(app(FinancialReportService::class)),
            ]),
        ]);
    }
}
