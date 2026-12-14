<?php

namespace App\Modules\Accounts\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use OwenIt\Auditing\Models\Audit;

final class LoginActivityReport
{
    public const DATE_TIME_FORMAT = 'M j, Y g:i:s A';

    public const ACTIVITY_TYPES = [
        'sign-in' => 'Sign-ins',
        'page' => 'Page visits',
        'change' => 'Audited actions',
    ];

    /** @return Builder<Audit> */
    public static function queryFor(User $viewer): Builder
    {
        $query = Audit::query()->where('user_type', $viewer->getMorphClass());

        return $viewer->hasRole('super_admin') ? $query : $query->where('user_id', $viewer->getKey());
    }

    public static function filterType(Builder $query, ?string $kind): Builder
    {
        return match ($kind) {
            'sign-in' => $query->where('event', AccountActivity::SIGNED_IN),
            'page' => $query->where('event', AccountActivity::PAGE_OPENED),
            'change' => $query->whereNotIn('event', [AccountActivity::SIGNED_IN, AccountActivity::PAGE_OPENED]),
            default => $query,
        };
    }

    public static function filterDates(Builder $query, array $data): Builder
    {
        return $query
            ->when($data['from'] ?? null, fn (Builder $query, string $date): Builder => $query->where('created_at', '>=', Carbon::parse($date)->startOfDay()))
            ->when($data['to'] ?? null, fn (Builder $query, string $date): Builder => $query->where('created_at', '<', Carbon::parse($date)->startOfDay()->addDay()));
    }

    public static function eventLabel(string $state): string
    {
        return match ($state) {
            AccountActivity::SIGNED_IN => 'Signed in',
            AccountActivity::PAGE_OPENED => 'Page opened',
            default => Str::headline($state),
        };
    }

    public static function module(Audit $record): ?string
    {
        return $record->event === AccountActivity::PAGE_OPENED
            ? ($record->new_values['module'] ?? null)
            : AccountActivity::module($record->auditable_type);
    }

    public static function target(Audit $record): ?string
    {
        return match ($record->event) {
            AccountActivity::SIGNED_IN => null,
            AccountActivity::PAGE_OPENED => $record->new_values['page'] ?? null,
            default => Str::headline(class_basename($record->auditable_type)).' #'.$record->auditable_id,
        };
    }

    public static function changedFields(Audit $record): ?string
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
