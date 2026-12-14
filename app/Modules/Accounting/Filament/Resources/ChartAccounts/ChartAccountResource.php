<?php

namespace App\Modules\Accounting\Filament\Resources\ChartAccounts;

use App\Modules\Accounting\Enums\AccountType;
use App\Modules\Accounting\Filament\Pages\Books\GeneralLedger;
use App\Modules\Accounting\Models\ChartAccount;
use App\Modules\Accounting\Services\FinancialReportService;
use App\Modules\Accounts\Support\PageAccess;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Accounting > Chart of Accounts: the accounts of the books (code, name, type, contra, parent). Accounts the system
 * posts to (system_key) can be renamed and renumbered but not deleted or deactivated; an account with entries is
 * deactivated instead of deleted. books.view to see, books.manage to change.
 */
class ChartAccountResource extends Resource
{
    protected static ?string $model = ChartAccount::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedListBullet;

    protected static string|UnitEnum|null $navigationGroup = 'Accounting';

    protected static ?int $navigationSort = 10;

    protected static ?string $navigationLabel = 'Chart of Accounts';

    protected static ?string $modelLabel = 'account';

    protected static ?string $slug = 'books/chart-of-accounts';

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class) && static::canViewAny();
    }

    public static function canViewAny(): bool
    {
        return (bool) auth()->user()?->can('books.view');
    }

    public static function canCreate(): bool
    {
        return (bool) auth()->user()?->can('books.manage');
    }

    public static function canEdit(Model $record): bool
    {
        return (bool) auth()->user()?->can('books.manage');
    }

    public static function canDelete(Model $record): bool
    {
        return (bool) auth()->user()?->can('books.manage') && ! $record->system_key && ! $record->lines()->exists();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Grid::make(['default' => 1, 'md' => 3])->schema([
                TextInput::make('code')->required()->maxLength(20)->unique(ignoreRecord: true)->placeholder('1010'),
                TextInput::make('name')->required()->maxLength(150)->columnSpan(['md' => 2]),
                Select::make('type')->options(AccountType::class)->required()
                    ->disabled(fn (?ChartAccount $record) => (bool) $record?->system_key),
                Select::make('parent_id')->label('Under (parent account)')->searchable()
                    ->options(fn (?ChartAccount $record) => ChartAccount::query()->whereKeyNot($record?->id)->orderBy('code')->get()
                        ->mapWithKeys(fn (ChartAccount $a) => [$a->id => $a->label()])->all()),
                Toggle::make('is_contra')->label('Contra account')->inline(false)
                    ->helperText('Reduces its type (allowance, accumulated depreciation, discounts).')
                    ->disabled(fn (?ChartAccount $record) => (bool) $record?->system_key),
                TextInput::make('description')->maxLength(255)->columnSpan(['md' => 2]),
                Toggle::make('is_active')->label('Active')->default(true)->inline(false)
                    ->disabled(fn (?ChartAccount $record) => (bool) $record?->system_key),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('code')
            ->paginated([25, 50, 100])->defaultPaginationPageOption(100)
            ->columns([
                TextColumn::make('code')->searchable()->sortable()->weight('bold'),
                TextColumn::make('name')->searchable()->sortable()
                    ->description(fn (ChartAccount $record) => $record->parent ? 'Under '.$record->parent->label() : null),
                TextColumn::make('type')->badge()->sortable()
                    ->formatStateUsing(fn (AccountType $state, ChartAccount $record) => $state->getLabel().($record->is_contra ? ' (contra)' : '')),
                TextColumn::make('balance')->label('Balance')->alignEnd()
                    ->state(function (ChartAccount $record) {
                        static $totals;
                        $totals ??= app(FinancialReportService::class)->totals(null, null);
                        $t = $totals->get($record->id);

                        return $t ? $record->balanceFrom($t['debit'], $t['credit']) : 0;
                    })
                    ->numeric(2),
                IconColumn::make('system_key')->label('Auto posting')->boolean()
                    ->tooltip(fn (ChartAccount $record) => $record->system_key ? 'The system posts to this account automatically.' : null),
                IconColumn::make('is_active')->label('Active')->boolean(),
            ])
            ->filters([
                SelectFilter::make('type')->options(AccountType::class),
                TernaryFilter::make('is_active')->label('Active'),
            ])
            ->recordActions([
                Action::make('ledger')->label('Ledger')->icon(Heroicon::OutlinedBookOpen)->link()
                    ->visible(fn () => GeneralLedger::canAccess())
                    ->url(fn (ChartAccount $record) => GeneralLedger::getUrl(['account' => $record->id])),
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageChartAccounts::route('/')];
    }
}
