<?php

namespace App\Modules\HR\Filament\Pages;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\HR\Enums\PersonnelScreen;
use App\Modules\HR\Filament\Resources\Employees\EmployeeResource;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Services\EmployeeDocumentService;
use App\Modules\Registrar\Filament\Pages\FacultySubjects;
use Filament\Actions\Action;
use Filament\Infolists\Components\TextEntry;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;

use function Filament\Support\original_request;

class Personnel extends Page
{
    protected static ?string $slug = 'personnel';

    protected static ?string $title = 'Personnel';

    private const MENU = [
        '201-file' => '201 File',
        'batch-print' => '201 File (Batch Print)',
        'manage-team' => 'Manage Team',
        'personal-data' => 'Personal Data',
        'contact-info' => 'Contact Info',
        'family-data' => "Spouse / Children's Data",
        'previous-employment' => 'Previous Employment',
        'service-record' => 'Service Record',
        'education' => 'Education',
        'awards' => 'Awards / Citations / Recognitions',
        'scholarships' => 'Scholarships / Research Works',
        'licenses' => 'Licenses',
        'exams' => 'Exams Taken',
        'skills' => 'Skills',
        'trainings' => 'Trainings',
        'official-business' => 'Official Business',
        'languages' => 'Languages',
        'group-affiliations' => 'Group Affiliations',
        'extra-activities' => 'Extra Activities / Services',
        'offenses' => 'Offenses',
        'separation' => 'Exit Interview / Separation',
        'rehire' => 'Re-Hire Employee',
        'employee-picture' => 'Upload Employee Picture',
        'assign-rfid' => 'Assign RFID Card',
        'fingerprint-enrollment' => 'Fingerprint Enrollment',
        'faculty-subjects' => 'Subjects To Handle',
        'salary-benefits' => 'Salary/Benefits/Incentives Mgmt',
    ];

    private const EDITOR_SCREENS = ['manage-team', 'separation', 'employee-picture', 'salary-benefits'];

    /** Screens of this page, each ticked on its own on User accounts (page "hr.personnel.<screen>"). */
    public const SCREEN_PAGES = ['201-file', 'contact-info', 'manage-team', 'separation', 'employee-picture', 'salary-benefits'];

    public static function permissionKey(string $screen): string
    {
        return 'hr.personnel.'.$screen;
    }

    public static function screenLabel(string $screen): string
    {
        return self::MENU[$screen];
    }

    /** The user may open the screen: its page, the employee records and, for editing screens, sensitive data. */
    public static function canAccessScreen(string $screen): bool
    {
        return in_array($screen, self::SCREEN_PAGES, true) && PageAccess::allowsPage(self::permissionKey($screen))
            && EmployeeResource::canViewAny()
            && (! in_array($screen, self::EDITOR_SCREENS, true) || EmployeeResource::canSeeSensitive());
    }

    #[Locked]
    public string $screen = '201-file';

    #[Url(as: 'employee', history: true)]
    public int|string|null $employeeId = null;

    public static function canAccess(): bool
    {
        return EmployeeResource::canAccess() || array_any(self::SCREEN_PAGES, fn (string $screen): bool => self::canAccessScreen($screen))
            || PreviousEmploymentRecord::canAccess()
            || ServiceRecordAndEducation::canAccess() || OfficialBusiness::canAccess()
            || PersonnelMaintenance::canAccess() || PersonnelBatchPrint::canAccess()
            || BiometricEnrollmentPage::canAccessScreen('rfid') || BiometricEnrollmentPage::canAccessScreen('fingerprint');
    }

    public static function getNavigationItems(): array
    {
        $children = [];
        $canManagePersonnel = EmployeeResource::canAccess() && EmployeeResource::canSeeSensitive();
        // Screens not given are left out of the menu, even for those who manage personnel.

        foreach (self::MENU as $screen => $label) {
            $url = self::menuUrl($screen);
            if ($url === null && (! $canManagePersonnel || in_array($screen, self::SCREEN_PAGES, true))) {
                continue;
            }

            $children[] = NavigationItem::make($label)->url($url)
                ->activeWhen(fn (): bool => self::isMenuPage($screen));
        }

        return [
            NavigationItem::make('Personnel')->group('HR')->sort(10)->icon(Heroicon::OutlinedIdentification)
                ->extraAttributes(['data-sidebar-section' => 'personnel'])
                ->childItems($children),
        ];
    }

    private static function menuUrl(string $screen): ?string
    {
        $maintenance = PersonnelScreen::tryFrom($screen);
        if ($maintenance !== null) {
            if (! PersonnelMaintenance::canAccessScreen($maintenance)) {
                return null;
            }

            return $maintenance === PersonnelScreen::BatchPrint ? PersonnelBatchPrint::getUrl() : PersonnelMaintenance::getUrl(['screen' => $screen]);
        }

        return match ($screen) {
            '201-file', 'contact-info', 'manage-team', 'separation', 'employee-picture', 'salary-benefits' => self::canAccessScreen($screen)
                ? self::getUrl(['screen' => $screen]) : null,
            'personal-data' => EmployeeResource::canAccess() ? EmployeeResource::getUrl() : null,
            'previous-employment' => PreviousEmploymentRecord::canAccess() ? PreviousEmploymentRecord::getUrl() : null,
            'service-record', 'education' => ServiceRecordAndEducation::canAccessScreen($screen)
                ? ServiceRecordAndEducation::getUrl(['screen' => $screen]) : null,
            'official-business' => OfficialBusiness::canAccess() ? OfficialBusiness::getUrl() : null,
            'assign-rfid' => BiometricEnrollmentPage::canAccessScreen('rfid') ? BiometricEnrollmentPage::getUrl(['screen' => 'rfid']) : null,
            'fingerprint-enrollment' => BiometricEnrollmentPage::canAccessScreen('fingerprint') ? BiometricEnrollmentPage::getUrl() : null,
            'faculty-subjects' => FacultySubjects::canAccess() ? FacultySubjects::getUrl() : null,
            default => null,
        };
    }

    private static function isMenuPage(string $screen): bool
    {
        $request = original_request();
        $maintenance = PersonnelScreen::tryFrom($screen);
        if ($maintenance !== null) {
            return $maintenance === PersonnelScreen::BatchPrint
                ? $request->routeIs(PersonnelBatchPrint::getRouteName())
                : $request->routeIs(PersonnelMaintenance::getRouteName()) && $request->query('screen') === $screen;
        }

        return match ($screen) {
            'personal-data' => $request->routeIs(EmployeeResource::getRouteBaseName().'.*'),
            'previous-employment' => $request->routeIs(PreviousEmploymentRecord::getRouteName()),
            'service-record', 'education' => $request->routeIs(ServiceRecordAndEducation::getRouteName())
                && $request->query('screen', 'service-record') === $screen,
            'official-business' => $request->routeIs(OfficialBusiness::getRouteName()),
            'assign-rfid' => $request->routeIs(BiometricEnrollmentPage::getRouteName()) && $request->query('screen') === 'rfid',
            'fingerprint-enrollment' => $request->routeIs(BiometricEnrollmentPage::getRouteName())
                && $request->query('screen', 'fingerprint') === 'fingerprint',
            'faculty-subjects' => $request->routeIs(FacultySubjects::getRouteName()) && FacultySubjects::canAccess(),
            default => $request->routeIs(self::getRouteName()) && $request->query('screen', '201-file') === $screen,
        };
    }

    public function mount(): void
    {
        $screen = request()->query('screen', '201-file');
        abort_unless(is_string($screen) && in_array($screen, ['201-file', 'contact-info', ...self::EDITOR_SCREENS], true), 404);
        $this->screen = $screen;
        $this->hydrate();
    }

    public function hydrate(): void
    {
        abort_unless(self::canAccessScreen($this->screen), 403);
    }

    public function getTitle(): string
    {
        return self::MENU[$this->screen];
    }

    public function getSubheading(): ?string
    {
        return match ($this->screen) {
            'separation' => 'Open an active employee’s profile to record a separation.',
            'salary-benefits' => 'Open the employee’s contracts to manage pay rates.',
            default => null,
        };
    }

    #[Computed]
    public function employee(): ?Employee
    {
        if (! ctype_digit((string) $this->employeeId)) {
            return null;
        }

        $employee = Employee::withTrashed($this->screen === '201-file')
            ->when($this->screen === 'separation', fn ($query) => $query->active())
            ->find($this->employeeId);

        return $employee !== null && EmployeeResource::canView($employee) ? $employee : null;
    }

    public function content(Schema $schema): Schema
    {
        $employeeFields = $this->screen === '201-file'
            ? [View::make('hr::documents.employee-file-preview')->columnSpanFull()->viewData(function (): array {
                $employee = $this->employee;

                return $employee ? app(EmployeeDocumentService::class)->employeeFileData(
                    $employee,
                    fullFile: (bool) auth()->user()?->can('viewSensitive', $employee),
                ) : [];
            })]
            : [
                TextEntry::make('name')->state(fn (): ?string => $this->employee?->full_name),
                TextEntry::make('number')->label('Employee ID')->state(fn (): ?string => $this->employee?->employee_no),
            ];

        return $schema->components([
            Section::make()->schema([
                EmployeeResource::employeePicker(
                    'employeeId',
                    includeArchived: $this->screen === '201-file',
                    modifyQueryUsing: $this->screen === 'separation' ? fn ($query) => $query->active() : null,
                    forEditing: in_array($this->screen, self::EDITOR_SCREENS, true),
                )->afterStateUpdated(function (): void {
                    unset($this->employee);
                }),
            ]),
            Section::make('Employee')->visible(fn (): bool => $this->employee !== null)
                ->columns(2)->schema($employeeFields)
                ->headerActions([
                    Action::make('openEmployee')->label(fn (): string => $this->employeeActionLabel())
                        ->url(fn (): ?string => $this->employeeUrl()),
                    Action::make('print201')->label('Print 201 File')->icon(Heroicon::OutlinedPrinter)
                        ->visible(fn (): bool => $this->screen === '201-file' && $this->employee !== null
                            && (bool) auth()->user()?->can('viewSensitive', $this->employee))
                        ->url(fn (): ?string => $this->employee ? route('documents.employee-201', $this->employee) : null, shouldOpenInNewTab: true),
                ]),
        ]);
    }

    private function employeeActionLabel(): string
    {
        return match ($this->screen) {
            '201-file' => 'Open employee profile',
            'manage-team' => 'Edit team',
            'contact-info' => EmployeeResource::canSeeSensitive() ? 'Edit contact info' : 'View contact info',
            'employee-picture' => 'Upload employee picture',
            'salary-benefits' => 'Open contracts',
            default => 'Open employee profile',
        };
    }

    private function employeeUrl(): ?string
    {
        $employee = $this->employee;
        if ($employee === null) {
            return null;
        }

        $profile = EmployeeResource::getUrl('view', ['record' => $employee]);
        $edit = fn (string $section): string => EmployeeResource::getUrl('edit', ['record' => $employee]).'#'.$section;

        return match ($this->screen) {
            'manage-team' => $edit('current-employment'),
            'contact-info' => EmployeeResource::canEdit($employee) ? $edit('contact-info') : $profile,
            'employee-picture' => $edit('employee-photo'),
            'salary-benefits' => EmployeeResource::getUrl('view', ['record' => $employee, 'relation' => 0]).'#employee-contracts',
            default => $profile,
        };
    }
}
