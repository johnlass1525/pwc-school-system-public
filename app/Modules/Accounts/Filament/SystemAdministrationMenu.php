<?php

namespace App\Modules\Accounts\Filament;

use App\Modules\Accounts\Enums\ApplicationFixScreen;
use App\Modules\Accounts\Enums\ParameterScreen;
use App\Modules\Accounts\Filament\Pages\AccountAccessChanges;
use App\Modules\Accounts\Filament\Pages\ApplicationFix;
use App\Modules\Accounts\Filament\Pages\FinalGradeModification;
use App\Modules\Accounts\Filament\Pages\LoginActivity;
use App\Modules\Accounts\Filament\Pages\ParentAccounts;
use App\Modules\Accounts\Filament\Pages\SetParameters;
use App\Modules\Accounts\Filament\Pages\StudentPassword;
use App\Modules\Accounts\Filament\Pages\SystemColorScheme;
use App\Modules\Accounts\Filament\Resources\Users\UserResource;
use App\Modules\HR\Filament\Pages\BiometricEnrollmentPage;
use App\Modules\HR\Filament\Resources\Employees\EmployeeResource;
use App\Modules\HR\Filament\Resources\Employees\Pages\CreatePersonnelProfile;
use App\Modules\Registrar\Filament\Pages\AddSubjects;
use App\Modules\Registrar\Filament\Pages\Grades\GradingSystem;
use App\Modules\Registrar\Filament\Pages\MinimumSubjectCapacity;
use App\Modules\Registrar\Filament\Pages\OverrideStudentLoad;
use App\Modules\Registrar\Filament\Pages\RegistrarReports\MessageSystem;
use App\Modules\Registrar\Filament\Pages\StudentOverloadDetail;
use App\Modules\Registrar\Filament\Pages\StudentRepeater;
use App\Modules\Registrar\Filament\Resources\Rooms\RoomResource;
use App\Modules\Registrar\Filament\Resources\SchoolYears\SchoolYearResource;
use App\Support\Filament\SidebarSection;
use Filament\Navigation\NavigationItem;

use function Filament\Support\original_request;

final class SystemAdministrationMenu
{
    public const GROUP = 'System Administration';

    /** @return list<NavigationItem> */
    public static function navigationItems(): array
    {
        $canManageAccounts = UserResource::canAccess();
        $canManageProfiles = CreatePersonnelProfile::canAccess();

        return array_values(array_filter([
            self::section('User Management', [
                'User Accounts' => $canManageAccounts ? UserResource::getUrl() : null,
                'Profile' => $canManageProfiles ? EmployeeResource::getUrl('profile') : null,
                'Login Activity' => $canManageAccounts || $canManageProfiles ? LoginActivity::getUrl() : null,
                ...(BiometricEnrollmentPage::canAccessScreen('rfid') ? [
                    'Assign RFID to Login ID' => BiometricEnrollmentPage::getUrl(['screen' => 'rfid']),
                ] : []),
                ...(BiometricEnrollmentPage::canAccessScreen('fingerprint') ? [
                    'Fingerprint Enrollment' => BiometricEnrollmentPage::getUrl(),
                ] : []),
                ...(BiometricEnrollmentPage::canAccessScreen('bypass') ? [
                    'Fingerprint Bypass' => BiometricEnrollmentPage::getUrl(['screen' => 'bypass']),
                ] : []),
                ...(StudentPassword::canAccess() ? ['Student Password' => StudentPassword::getUrl()] : []),
                ...(ParentAccounts::canAccess() ? ['Parent Accounts' => ParentAccounts::getUrl()] : []),
            ]),
            self::section('Set Parameters', [
                'Set System Dates' => SchoolYearResource::canAccess() ? SchoolYearResource::getUrl() : null,
                ...(SystemColorScheme::canAccess() ? ['Set System Color Scheme' => SystemColorScheme::getUrl()] : []),
                ...self::parameterLinks(ParameterScreen::Birthday, ParameterScreen::Curriculum, ParameterScreen::Fees),
                'Grade Sheet Setting' => GradingSystem::canAccess() ? GradingSystem::getUrl() : null,
                ...self::parameterLinks(ParameterScreen::Security, ParameterScreen::Validity, ParameterScreen::School, ParameterScreen::Links),
                'Message System' => MessageSystem::canAccess() ? MessageSystem::getUrl() : null,
                ...self::parameterLinks(ParameterScreen::Advising, ParameterScreen::Other),
            ]),
            self::section('Override Parameters', [
                'Room Capacity' => RoomResource::canAccess() ? RoomResource::getUrl() : null,
                'Allow Pre-requisite Subject' => AddSubjects::canAccess() ? AddSubjects::getUrl() : null,
                'Min. Subject Capacity' => MinimumSubjectCapacity::canAccess() ? MinimumSubjectCapacity::getUrl() : null,
                'Student Load' => OverrideStudentLoad::canAccess() ? OverrideStudentLoad::getUrl() : null,
                'Student Overload Detail' => StudentOverloadDetail::canAccess() ? StudentOverloadDetail::getUrl() : null,
                'Student Repeater' => StudentRepeater::canAccess() ? StudentRepeater::getUrl() : null,
            ]),
            self::section('Application Fix', collect(ApplicationFixScreen::cases())
                ->filter(fn (ApplicationFixScreen $screen): bool => ApplicationFix::canAccessScreen($screen))
                ->mapWithKeys(fn (ApplicationFixScreen $screen): array => [$screen->label() => ApplicationFix::getUrl(['screen' => $screen->value])])->all()),
            self::section('System Tracking', [
                ...(FinalGradeModification::canAccess() ? ['Final Grade Modification' => FinalGradeModification::getUrl()] : []),
                ...(AccountAccessChanges::canAccess() ? ['Account Access Changes' => AccountAccessChanges::getUrl()] : []),
            ]),
        ]));
    }

    public static function canAccessOverridePages(): bool
    {
        return MinimumSubjectCapacity::canAccess() || StudentOverloadDetail::canAccess() || StudentRepeater::canAccess();
    }

    public static function canAccessTrackingPages(): bool
    {
        return FinalGradeModification::canAccess() || AccountAccessChanges::canAccess();
    }

    /** @return array<string, ?string> */
    private static function parameterLinks(ParameterScreen ...$screens): array
    {
        $links = [];
        foreach ($screens as $screen) {
            $links[$screen->label()] = SetParameters::canAccessScreen($screen) ? SetParameters::getUrl(['screen' => $screen->value]) : null;
        }

        return $links;
    }

    /** @param array<string, ?string> $links */
    private static function section(string $label, array $links): ?NavigationItem
    {
        if (! array_filter($links)) {
            return null;
        }

        if (! UserResource::canAccess()) {
            $links = array_filter($links);
        }

        $items = [];

        foreach ($links as $name => $url) {
            $items[] = NavigationItem::make($name)->url($url)
                ->activeWhen(fn (): bool => $url !== null && self::isActive($name, $url));
        }

        return SidebarSection::parent($label)->childItems($items);
    }

    private static function isActive(string $label, string $url): bool
    {
        $request = original_request();
        $accountRoute = UserResource::getRouteBaseName();

        return match ($label) {
            'User Accounts' => $request->routeIs($accountRoute.'.*'),
            'Profile' => $request->routeIs(EmployeeResource::getRouteBaseName().'.profile', EmployeeResource::getRouteBaseName().'.profile-edit'),
            'Assign RFID to Login ID' => $request->routeIs(BiometricEnrollmentPage::getRouteName())
                && $request->query('screen') === 'rfid',
            'Fingerprint Enrollment' => $request->routeIs(BiometricEnrollmentPage::getRouteName())
                && $request->query('screen', 'fingerprint') === 'fingerprint',
            'Fingerprint Bypass' => $request->routeIs(BiometricEnrollmentPage::getRouteName())
                && $request->query('screen') === 'bypass',
            default => $request->routeIs(SetParameters::getRouteName(), ApplicationFix::getRouteName())
                ? $request->fullUrl() === $url
                : $request->url() === $url,
        };
    }
}
