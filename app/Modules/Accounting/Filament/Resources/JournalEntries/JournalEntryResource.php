<?php

namespace App\Modules\Accounting\Filament\Resources\JournalEntries;

use App\Modules\Accounting\Models\ChartAccount;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Services\JournalService;
use App\Modules\Accounts\Support\PageAccess;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Accounting > General Journal: every journal entry (automatic from assessments, ORs and fee adjustments; manual;
 * reversals), filter by date, kind and account. New entry (books.manage): date, description, reference and balanced
 * lines. Entries are never edited or deleted: Reverse posts the opposite entry. Automatic entries follow their
 * source (correct the OR / assessment / adjustment instead).
 */
class JournalEntryResource extends Resource
{
    protected static ?string $model = JournalEntry::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    protected static string|UnitEnum|null $navigationGroup = 'Accounting';

    protected static ?int $navigationSort = 20;

    protected static ?string $navigationLabel = 'General Journal';

    protected static ?string $modelLabel = 'journal entry';

    protected static ?string $pluralModelLabel = 'journal entries';

    protected static ?string $slug = 'books/journal';

    protected static ?string $recordTitleAttribute = 'entry_no';

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class) && static::canViewAny();
    }

    public static function canViewAny(): bool
    {
        return (bool) auth()->user()?->can('books.view');
    }

    public static function canView(Model $record): bool
    {
        return static::canViewAny();
    }

    public static function canCreate(): bool
    {
        return (bool) auth()->user()?->can('books.manage');
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    /** @return array<int, string> active accounts, "code name" */
    public static function accountOptions(): array
    {
        return ChartAccount::query()->where('is_active', true)->orderBy('code')->get()->mapWithKeys(fn (ChartAccount $a) => [$a->id => $a->label()])->all();
    }

    public static function form(Schema $schema): Schema
    {
        $sum = fn (Get $get, string $side) => round(collect($get('lines') ?? [])->sum(fn ($l) => (float) ($l[$side] ?? 0)), 2);

        return $schema->columns(1)->components([
            Section::make('Entry')->schema([
                Grid::make(['default' => 1, 'md' => 4])->schema([
                    DatePicker::make('entry_date')->label('Date')->required()->default(today())->maxDate(today()->addYear()),
                    TextInput::make('reference')->label('Reference (voucher / document no.)')->maxLength(60),
                    TextInput::make('description')->required()->maxLength(255)->columnSpan(['md' => 2]),
                ]),
            ]),
            Repeater::make('lines')
                ->label('Lines')
                ->schema([
                    Select::make('chart_account_id')->label('Account')->options(fn () => self::accountOptions())->searchable()->required()->columnSpan(3),
                    TextInput::make('debit')->numeric()->minValue(0)->live(onBlur: true)->prefix('₱'),
                    TextInput::make('credit')->numeric()->minValue(0)->live(onBlur: true)->prefix('₱'),
                    TextInput::make('memo')->maxLength(255)->columnSpan(2),
                ])
                ->columns(7)
                ->minItems(2)
                ->defaultItems(2)
                ->addActionLabel('Add line')
                ->helperText(fn (Get $get) => sprintf('Debits ₱%s · Credits ₱%s%s', number_format($sum($get, 'debit'), 2), number_format($sum($get, 'credit'), 2),
                    $sum($get, 'debit') === $sum($get, 'credit') ? '' : ' · not balanced')),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['lines.account', 'poster']))
            ->defaultSort(fn (Builder $query) => $query->orderByDesc('entry_date')->orderByDesc('id'))
            ->paginated([25, 50, 100])->defaultPaginationPageOption(25)
            ->columns([
                TextColumn::make('entry_no')->label('Entry no.')->searchable()->sortable()->weight('bold'),
                TextColumn::make('entry_date')->label('Date')->date('M j, Y')->sortable(),
                TextColumn::make('description')->searchable()->wrap()
                    ->description(fn (JournalEntry $record) => $record->lines->map(fn ($l) => ($l->debit > 0 ? 'Dr ' : 'Cr ').$l->account?->label().' '.number_format((float) max($l->debit, $l->credit), 2))->implode(' · ')),
                TextColumn::make('reference')->searchable()->placeholder('-'),
                TextColumn::make('kind')->label('Source')->badge()
                    ->state(fn (JournalEntry $record) => $record->sourceLabel())
                    ->color(fn (JournalEntry $record) => match ($record->kind) {
                        'manual' => 'info', 'reversal' => 'danger', default => 'gray'
                    }),
                TextColumn::make('total')->label('Amount')->numeric(2)->alignEnd(),
                TextColumn::make('reversed_by_id')->label('Status')->badge()
                    ->state(fn (JournalEntry $record) => $record->isReversed() ? 'Reversed' : 'Posted')
                    ->color(fn (string $state) => $state === 'Reversed' ? 'warning' : 'success'),
            ])
            ->filters([
                Filter::make('dates')->schema([DatePicker::make('from'), DatePicker::make('until')])->columns(2)
                    ->query(fn (Builder $q, array $data) => $q
                        ->when($data['from'] ?? null, fn ($q, $d) => $q->whereDate('entry_date', '>=', $d))
                        ->when($data['until'] ?? null, fn ($q, $d) => $q->whereDate('entry_date', '<=', $d))),
                SelectFilter::make('source')->label('Source')
                    ->options(['manual' => 'Manual entries', 'reversal' => 'Reversals', ...JournalEntry::SOURCES])
                    ->query(fn (Builder $q, array $data) => match ($data['value'] ?? null) {
                        null, '' => $q,
                        'manual', 'reversal' => $q->where('kind', $data['value']),
                        default => $q->where('kind', 'auto')->where('source_type', $data['value']),
                    }),
                SelectFilter::make('account')->label('Account')->searchable()->options(fn () => self::accountOptions())
                    ->query(fn (Builder $q, array $data) => $q->when($data['value'] ?? null, fn ($q, $id) => $q->whereHas('lines', fn ($l) => $l->where('chart_account_id', $id)))),
            ])
            ->recordActions([ViewAction::make(), self::reverseAction()]);
    }

    /** Reverse a manual entry (automatic entries follow their source). */
    public static function reverseAction(): Action
    {
        return Action::make('reverse')->label('Reverse')->icon(Heroicon::OutlinedArrowUturnLeft)->color('danger')
            ->visible(fn (JournalEntry $record) => auth()->user()?->can('books.manage') && $record->kind === 'manual' && ! $record->isReversed())
            ->schema([
                DatePicker::make('date')->label('Reversal date')->required()->default(today()),
                Textarea::make('reason')->required()->maxLength(200)->rows(2),
            ])
            ->modalDescription('Posts the opposite entry; the original stays in the journal, marked reversed.')
            ->action(function (JournalEntry $record, array $data) {
                $reversal = app(JournalService::class)->reverse($record, $data['date'], $data['reason']);
                Notification::make()->success()->title("{$record->entry_no} reversed by {$reversal->entry_no}")->send();
            });
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            View::make('accounting::books.journal-entry'),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListJournalEntries::route('/'),
            'create' => Pages\CreateJournalEntry::route('/create'),
            'view' => Pages\ViewJournalEntry::route('/{record}'),
        ];
    }
}
