<?php

namespace App\Modules\Accounts\Filament\Pages;

use App\Models\User;
use App\Modules\Accounts\Services\AccountActivity;
use App\Modules\Accounts\Services\LoginActivityReport;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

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

    protected function getHeaderActions(): array
    {
        return [
            Action::make('printActivity')->label('Print activity')->icon(Heroicon::OutlinedPrinter)
                ->disabled(fn (): bool => blank($this->printAccountId()))
                ->tooltip(fn (): ?string => blank($this->printAccountId()) ? 'Select an account to print.' : null)
                ->url(function (): ?string {
                    $account = $this->printAccountId();
                    if (blank($account)) {
                        return null;
                    }

                    $dates = $this->getTableFilterState('date');

                    return route('documents.login-activity', [
                        'account' => $account,
                        'from' => $dates['from'] ?? null,
                        'to' => $dates['to'] ?? null,
                        'kind' => $this->getTableFilterState('kind')['value'] ?? null,
                    ]);
                }, shouldOpenInNewTab: true),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(function (): Builder {
                $user = auth()->user();
                abort_unless($user instanceof User, 403);

                $query = LoginActivityReport::queryFor($user);

                return $user->hasRole('super_admin') ? $query->with('user') : $query;
            })
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Date and time')->dateTime(LoginActivityReport::DATE_TIME_FORMAT)->sortable(),
                TextColumn::make('user.name')->label('Account')->visible(self::canReviewOtherAccounts(...)),
                TextColumn::make('event')->label('Activity')->badge()
                    ->formatStateUsing(LoginActivityReport::eventLabel(...)),
                TextColumn::make('module')->state(LoginActivityReport::module(...)),
                TextColumn::make('target')->label('Page or record')->state(LoginActivityReport::target(...)),
                TextColumn::make('fields')->label('Fields changed')->wrap()
                    ->state(LoginActivityReport::changedFields(...)),
            ])
            ->filters([
                SelectFilter::make('user_id')->label('Account')->searchable()
                    ->options(fn (): array => self::canReviewOtherAccounts()
                        ? User::query()->orderBy('name')->pluck('name', 'id')->all()
                        : [])
                    ->default(fn (): ?int => auth()->id())
                    ->visible(self::canReviewOtherAccounts(...)),
                SelectFilter::make('kind')->label('Activity type')->options(LoginActivityReport::ACTIVITY_TYPES)
                    ->query(fn (Builder $query, array $data): Builder => LoginActivityReport::filterType($query, $data['value'] ?? null)),
                Filter::make('date')->label('Date range')
                    ->schema([
                        DatePicker::make('from')->label('From date'),
                        DatePicker::make('to')->label('To date'),
                    ])
                    ->query(LoginActivityReport::filterDates(...)),
            ])
            ->emptyStateHeading('No activity found');
    }

    private static function canReviewOtherAccounts(): bool
    {
        return (bool) auth()->user()?->hasRole('super_admin');
    }

    private function printAccountId(): int|string|null
    {
        return self::canReviewOtherAccounts()
            ? ($this->getTableFilterState('user_id')['value'] ?? null)
            : auth()->id();
    }
}
