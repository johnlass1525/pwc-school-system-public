<?php

namespace App\Modules\Accounts\Filament\Pages\Concerns;

use App\Modules\Accounts\Services\LoginActivityReport;
use App\Modules\Accounts\Support\PageAccess;
use Filament\Forms\Components\DatePicker;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;

abstract class SystemTrackingPage extends Page implements HasTable
{
    use InteractsWithTable;

    protected static bool $shouldRegisterNavigation = false;

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class);
    }

    public function hydrate(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    protected function dateRangeFilter(): Filter
    {
        return Filter::make('date')->label('Date range')
            ->schema([
                DatePicker::make('from')->label('From date'),
                DatePicker::make('to')->label('To date'),
            ])
            ->query(LoginActivityReport::filterDates(...));
    }
}
