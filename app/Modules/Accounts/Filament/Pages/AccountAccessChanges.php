<?php

namespace App\Modules\Accounts\Filament\Pages;

use App\Models\User;
use App\Modules\Accounts\Filament\Pages\Concerns\SystemTrackingPage;
use App\Modules\Accounts\Services\AccountService;
use App\Modules\Accounts\Support\PageAccess;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use OwenIt\Auditing\Models\Audit;

class AccountAccessChanges extends SystemTrackingPage
{
    protected static ?string $title = 'Account Access Changes';

    public function getSubheading(): string
    {
        return 'Staff role, permission, activation, and account validity changes.';
    }

    public function table(Table $table): Table
    {
        $pages = PageAccess::pages();

        return $table
            ->query(Audit::query()->where('auditable_type', (new User)->getMorphClass())
                ->where(fn (Builder $query): Builder => $query
                    ->where(fn (Builder $sync): Builder => $sync->where('event', 'sync')
                        ->where(fn (Builder $changes): Builder => $changes
                            ->whereJsonContainsKey('new_values->roles')->orWhereJsonContainsKey('old_values->roles')
                            ->orWhereJsonContainsKey('new_values->permissions')->orWhereJsonContainsKey('old_values->permissions')))
                    ->orWhere(fn (Builder $update): Builder => $update->where('event', 'updated')
                        ->where(fn (Builder $changes): Builder => $changes
                            ->whereJsonContainsKey('new_values->is_active')
                            ->orWhereJsonContainsKey('new_values->valid_from')->orWhereJsonContainsKey('new_values->valid_until'))))
                ->with(['auditable', 'user']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Date and time')->dateTime('M j, Y g:i:s A')->sortable(),
                TextColumn::make('account')->label('Affected account')
                    ->state(fn (Audit $record): string => $record->auditable?->name ?? "Account #{$record->auditable_id}")
                    ->description(fn (Audit $record): ?string => $record->auditable?->username)
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereHasMorph('auditable', User::class,
                        fn (Builder $accounts): Builder => $accounts
                            ->where(fn (Builder $names): Builder => $names->whereLike('username', "%{$search}%")->orWhereLike('name', "%{$search}%")))),
                TextColumn::make('change')->badge()->state(fn (Audit $record): string => $record->event === 'sync'
                    ? (array_key_exists('roles', ($record->old_values ?? []) + ($record->new_values ?? [])) ? 'Roles' : 'Permissions')
                    : 'Account settings'),
                TextColumn::make('previous')->label('Previous / removed')->wrap()->listWithLineBreaks()
                    ->state(fn (Audit $record): array => self::accessLabels($record->old_values ?? [], $pages))->placeholder('—'),
                TextColumn::make('updated')->label('Updated / added')->wrap()->listWithLineBreaks()
                    ->state(fn (Audit $record): array => self::accessLabels($record->new_values ?? [], $pages))->placeholder('—'),
                TextColumn::make('user.name')->label('Changed by')->placeholder('—'),
            ])
            ->filters([$this->dateRangeFilter()])
            ->emptyStateHeading('No matching account access changes');
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @param  array<string, array{string, string, class-string, list<string>}>  $pages
     * @return list<string>
     */
    private static function accessLabels(array $snapshot, array $pages): array
    {
        $details = [];

        foreach ((array) ($snapshot['roles'] ?? []) as $role) {
            if (is_string($role['name'] ?? null)) {
                $details[] = AccountService::roleLabel($role['name']);
            }
        }
        foreach ((array) ($snapshot['permissions'] ?? []) as $permission) {
            if (is_string($name = $permission['name'] ?? null)) {
                $details[] = $pages[str($name)->after('page.')->value()][0] ?? $name;
            }
        }
        if (array_key_exists('is_active', $snapshot)) {
            $details[] = $snapshot['is_active'] ? 'Active' : 'Inactive';
        }
        foreach (['valid_from' => 'Valid from', 'valid_until' => 'Valid until'] as $field => $label) {
            if (array_key_exists($field, $snapshot)) {
                $details[] = $label.' '.($snapshot[$field] ? substr((string) $snapshot[$field], 0, 10) : '—');
            }
        }

        return $details;
    }
}
