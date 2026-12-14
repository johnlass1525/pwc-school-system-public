<?php

namespace App\Modules\Accounts\Services;

use App\Models\User;
use Carbon\CarbonInterface;
use Filament\Pages\Page;
use Filament\Resources\Pages\Page as ResourcePage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use OwenIt\Auditing\Models\Audit;

use function Illuminate\Support\defer;

final class AccountActivity
{
    public const SIGNED_IN = 'signed_in';

    public const PAGE_OPENED = 'page_opened';

    public const PAGE_VISIT_RETENTION_DAYS = 90;

    public const SIGN_IN_RETENTION_MONTHS = 12;

    private const PRUNE_BATCH_SIZE = 1000;

    private const PRUNE_LOCK = 'accounts:prune-login-activity';

    public function recordSignIn(User $user): void
    {
        $this->record($user, self::SIGNED_IN, []);
    }

    /** @param class-string<Page> $page */
    public function recordPage(User $user, string $page): void
    {
        $label = $page::getNavigationLabel();
        if (is_subclass_of($page, ResourcePage::class)) {
            $label = $page::getResource()::getNavigationLabel().' · '.Str::headline($page::getResourcePageName());
        }

        $this->record($user, self::PAGE_OPENED, ['module' => self::module($page), 'page' => (string) $label]);
    }

    public static function module(string $type): string
    {
        if (str_starts_with($type, 'App\\Modules\\')) {
            return Str::before(Str::after($type, 'App\\Modules\\'), '\\');
        }

        return $type === User::class || str_starts_with($type, 'App\\Filament\\Auth\\') ? 'Accounts' : 'System';
    }

    public function pruneAfterLogin(): void
    {
        $completedKey = self::PRUNE_LOCK.':'.today()->toDateString();

        defer(function () use ($completedKey): void {
            if (Cache::has($completedKey)) {
                return;
            }

            Cache::lock(self::PRUNE_LOCK, 3600)->get(function () use ($completedKey): void {
                if (Cache::has($completedKey)) {
                    return;
                }

                $this->pruneExpired();
                Cache::put($completedKey, true, now()->addDays(2));
            });
        }, self::PRUNE_LOCK);
    }

    /** @return array{page_visits: int, sign_ins: int} */
    public function pruneExpired(): array
    {
        $now = now()->toImmutable();

        return [
            'page_visits' => $this->pruneBefore(self::PAGE_OPENED, $now->subDays(self::PAGE_VISIT_RETENTION_DAYS)),
            'sign_ins' => $this->pruneBefore(self::SIGNED_IN, $now->subMonthsNoOverflow(self::SIGN_IN_RETENTION_MONTHS)),
        ];
    }

    private function pruneBefore(string $event, CarbonInterface $cutoff): int
    {
        $total = 0;
        do {
            $deleted = Audit::query()
                ->where('event', $event)->where('created_at', '<', $cutoff)
                ->orderBy('created_at')->orderBy('id')->limit(self::PRUNE_BATCH_SIZE)->delete();
            $total += $deleted;
        } while ($deleted === self::PRUNE_BATCH_SIZE);

        return $total;
    }

    /** @param array{module?: string, page?: string} $details */
    private function record(User $user, string $event, array $details): void
    {
        if (! config('audit.enabled')) {
            return;
        }

        Audit::query()->create([
            'user_id' => $user->getKey(),
            'user_type' => $user->getMorphClass(),
            'auditable_id' => $user->getKey(),
            'auditable_type' => $user->getMorphClass(),
            'event' => $event,
            'new_values' => $details,
        ]);
    }
}
