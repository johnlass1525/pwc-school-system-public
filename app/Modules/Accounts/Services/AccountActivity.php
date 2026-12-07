<?php

namespace App\Modules\Accounts\Services;

use App\Models\User;
use Filament\Pages\Page;
use Filament\Resources\Pages\Page as ResourcePage;
use Illuminate\Support\Str;
use OwenIt\Auditing\Models\Audit;

final class AccountActivity
{
    public const SIGNED_IN = 'signed_in';

    public const PAGE_OPENED = 'page_opened';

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
