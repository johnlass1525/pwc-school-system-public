<?php

namespace App\Modules\Accounts\Filament\Pages;

use App\Models\User;
use App\Modules\Accounts\Services\AccountActivity;
use Filament\Forms\Components\DatePicker;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use OwenIt\Auditing\Models\Audit;

class LoginActivity extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'login-activity';

    protected static ?string $title = 'Login Activity';

    protected static bool $shouldRegisterNavigation = false;

    public static function canAccess(): bool
    {
        return auth()->user() instanceof User;
    }

    public function getSubheading(): string
    {
        return sprintf('Page visits are kept for %d days and sign-ins for %d months. Audited changes are retained.',
            AccountActivity::PAGE_VISIT_RETENTION_DAYS,
            AccountActivity::SIGN_IN_RETENTION_MONTHS,
        );
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(function (): Builder {
                $user = auth()->user();
                abort_unless($user instanceof User, 403);

                $query = Audit::query()->where('user_type', $user->getMorphClass());

                return $user->hasRole('super_admin')
                    ? $query->with('user')
                    : $query->where('user_id', $user->getKey());
            })
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Date and time')->dateTime('M j, Y g:i:s A')->sortable(),
                TextColumn::make('user.name')->label('Account')->visible(self::canReviewOtherAccounts(...)),
                TextColumn::make('event')->label('Activity')->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        AccountActivity::SIGNED_IN => 'Signed in',
                        AccountActivity::PAGE_OPENED => 'Page opened',
                        default => Str::headline($state),
                    }),
                TextColumn::make('module')->state(fn (Audit $record): string => $record->event === AccountActivity::PAGE_OPENED
                    ? $record->new_values['module']
                    : AccountActivity::module($record->auditable_type)),
                TextColumn::make('target')->label('Page or record')->state(fn (Audit $record): ?string => match ($record->event) {
                    AccountActivity::SIGNED_IN => null,
                    AccountActivity::PAGE_OPENED => $record->new_values['page'],
                    default => Str::headline(class_basename($record->auditable_type)).' #'.$record->auditable_id,
                }),
                TextColumn::make('fields')->label('Fields changed')->wrap()
                    ->state(fn (Audit $record): ?string => self::changedFields($record)),
            ])
            ->filters([
                SelectFilter::make('user_id')->label('Account')->searchable()
                    ->options(fn (): array => self::canReviewOtherAccounts()
                        ? User::query()->orderBy('name')->pluck('name', 'id')->all()
                        : [])
                    ->default(fn (): ?int => auth()->id())
                    ->visible(self::canReviewOtherAccounts(...)),
                SelectFilter::make('kind')->label('Activity type')->options([
                    'sign-in' => 'Sign-ins',
                    'page' => 'Page visits',
                    'change' => 'Audited actions',
                ])->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                    'sign-in' => $query->where('event', AccountActivity::SIGNED_IN),
                    'page' => $query->where('event', AccountActivity::PAGE_OPENED),
                    'change' => $query->whereNotIn('event', [AccountActivity::SIGNED_IN, AccountActivity::PAGE_OPENED]),
                    default => $query,
                }),
                Filter::make('date')->label('Date range')
                    ->schema([
                        DatePicker::make('from')->label('From date'),
                        DatePicker::make('to')->label('To date'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $query, string $date): Builder => $query->where('created_at', '>=', Carbon::parse($date)->startOfDay()))
                        ->when($data['to'] ?? null, fn (Builder $query, string $date): Builder => $query->where('created_at', '<', Carbon::parse($date)->startOfDay()->addDay()))),
            ])
            ->emptyStateHeading('No activity found');
    }

    private static function canReviewOtherAccounts(): bool
    {
        return (bool) auth()->user()?->hasRole('super_admin');
    }

    private static function changedFields(Audit $record): ?string
    {
        if (in_array($record->event, [AccountActivity::SIGNED_IN, AccountActivity::PAGE_OPENED], true)) {
            return null;
        }

        return collect([...array_keys($record->old_values ?? []), ...array_keys($record->new_values ?? [])])
            ->unique()
            ->map(fn (string $field): string => Str::headline($field))
            ->implode(', ');
    }
}
