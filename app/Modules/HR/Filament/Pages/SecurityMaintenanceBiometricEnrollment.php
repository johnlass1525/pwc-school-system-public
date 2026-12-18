<?php

namespace App\Modules\HR\Filament\Pages;

use App\Modules\HR\Filament\Resources\Employees\SecurityMaintenanceResource;
use Filament\Navigation\NavigationItem;

use function Filament\Support\original_request;

class SecurityMaintenanceBiometricEnrollment extends BiometricEnrollmentPage
{
    protected static ?string $slug = 'security-maintenance-enrollment';

    protected static bool $shouldRegisterNavigation = true;

    protected static string $defaultPersonType = 'security-maintenance';

    private const MENU = [
        'rfid' => 'Assign RFID Card',
        'fingerprint' => 'Fingerprint Enrollment',
        'bypass' => 'Fingerprint Bypass',
    ];

    public static function canAccess(): bool
    {
        return array_any(array_keys(self::MENU), fn (string $screen): bool => static::canAccessScreen($screen));
    }

    public static function canAccessScreen(string $screen): bool
    {
        return isset(self::MENU[$screen]) && parent::canAccessScreen($screen);
    }

    public static function getNavigationItems(): array
    {
        $items = [];
        foreach (self::MENU as $screen => $label) {
            if (! static::canAccessScreen($screen)) {
                continue;
            }

            $items[] = NavigationItem::make($label)->group(SecurityMaintenanceResource::GROUP)->sort(50 + count($items))
                ->url(static::getUrl(['screen' => $screen]))
                ->isActiveWhen(fn (): bool => original_request()->routeIs(static::getRouteName())
                    && original_request()->query('screen', 'fingerprint') === $screen);
        }

        return $items;
    }
}
