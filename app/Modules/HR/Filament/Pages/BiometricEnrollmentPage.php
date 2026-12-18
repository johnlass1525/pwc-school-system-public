<?php

namespace App\Modules\HR\Filament\Pages;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\HR\Models\BiometricEnrollment;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\SecurityMaintenancePerson;
use App\Modules\HR\Services\BiometricEnrollmentService;
use App\Modules\HR\Services\FutronicScanner;
use App\Modules\Students\Models\Student;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

class BiometricEnrollmentPage extends Page
{
    protected static ?string $slug = 'biometric-enrollment';

    protected static ?string $title = 'Fingerprint Enrollment';

    protected static bool $shouldRegisterNavigation = false;

    protected static string $defaultPersonType = 'employee';

    private const SCREEN_PERMISSIONS = [
        'rfid' => 'hr.assign_rfid',
        'fingerprint' => 'hr.fingerprint_enrollment',
        'bypass' => 'hr.fingerprint_bypass',
    ];

    #[Locked]
    public string $screen = 'fingerprint';

    public bool $showCardNumber = false;

    public bool $showBypassedPeople = false;

    /** @var array<string, mixed> */
    public array $data = [];

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class) && (bool) auth()->user()?->can('hr.manage');
    }

    public static function canAccessScreen(string $screen): bool
    {
        $page = self::SCREEN_PERMISSIONS[$screen] ?? null;

        return $page !== null && PageAccess::allowsPage($page) && (bool) auth()->user()?->can('hr.manage');
    }

    public function mount(): void
    {
        $screen = request()->query('screen', 'fingerprint');
        abort_unless(is_string($screen) && isset(self::SCREEN_PERMISSIONS[$screen]), 404);
        $this->screen = $screen;
        $this->hydrate();
        $this->form->fill(['person_type' => static::$defaultPersonType]);
    }

    public function hydrate(): void
    {
        abort_unless(static::canAccessScreen($this->screen), 403);
    }

    public function getTitle(): string
    {
        return match ($this->screen) {
            'rfid' => 'Assign RFID Card',
            'bypass' => 'Fingerprint Bypass',
            default => static::$title,
        };
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Text::make('For fingerprint capture, open PWC at http://127.0.0.1:8000 on the PC connected to the scanner.')
                ->visible(fn (): bool => $this->screen === 'fingerprint' && ! $this->onWorkstation()),
            Section::make()->schema([
                EmbeddedSchema::make('form'),
                Text::make('Place a finger on the scanner, then select Scan and save fingerprint.')
                    ->visible(fn (): bool => $this->screen === 'fingerprint' && $this->onWorkstation()),
                Text::make('An enabled bypass lets the selected person record attendance by tapping their assigned RFID card.')
                    ->visible(fn (): bool => $this->screen === 'bypass'),
            ]),
            Section::make('Selected person')->visible(fn (): bool => $this->person !== null)
                ->columns(['default' => 1, 'sm' => 2, 'xl' => 4])
                ->schema([
                    ImageEntry::make('photo')->label('Profile photo')->disk('public')->circular()->imageSize(72)
                        ->state(fn (): ?string => $this->person?->photo_path)->placeholder('No photo'),
                    TextEntry::make('name')->label('Name')->state(fn (): ?string => $this->person?->full_name),
                    TextEntry::make('fingerprint_status')->label('Fingerprint')
                        ->state(fn (): string => $this->enrollment?->hasFingerprint() ? 'Enrolled' : 'Awaiting enrollment')
                        ->badge()->color(fn (): string => $this->enrollment?->hasFingerprint() ? 'success' : 'gray'),
                    Group::make([
                        TextEntry::make('assigned_card')->label('Assigned card')
                            ->state(fn (): ?string => $this->assignedCardDisplay())
                            ->helperText(fn (): ?string => $this->screen === 'rfid' && $this->showCardNumber
                                && $this->enrollment?->hasCard() && $this->enrollment->card_number === null
                                ? 'Tap the same RFID card and select Save RFID card to make its full number available.'
                                : null)
                            ->placeholder('No card assigned'),
                        Checkbox::make('showCardNumber')->label('Show RFID number')->live()
                            ->visible(fn (): bool => $this->screen === 'rfid' && (bool) $this->enrollment?->hasCard()),
                    ])->dense(),
                    TextEntry::make('bypass_status')->label('Fingerprint bypass')
                        ->state(fn (): string => $this->enrollment?->fingerprint_bypass ? 'Enabled' : 'Disabled')
                        ->badge()->color(fn (): string => $this->enrollment?->fingerprint_bypass ? 'warning' : 'gray')
                        ->helperText(fn (): ?string => $this->screen === 'bypass' && ! $this->enrollment?->hasCard()
                            ? 'Assign an RFID card first.' : null)
                        ->visible(fn (): bool => $this->screen === 'bypass' || (bool) $this->enrollment?->fingerprint_bypass),
                ]),
            ...($this->screen === 'bypass' ? [
                Actions::make([
                    Action::make('toggleBypassedPeople')
                        ->label(fn (): string => $this->showBypassedPeople ? 'Hide bypassed list' : 'Show all bypassed')
                        ->color('gray')
                        ->extraAttributes(fn (): array => ['aria-expanded' => $this->showBypassedPeople ? 'true' : 'false'])
                        ->action(function (): void {
                            $this->showBypassedPeople = ! $this->showBypassedPeople;
                        }),
                ])->key('bypassedPeopleActions'),
                Group::make([
                    $this->bypassTable('employee', 'Employees with bypass enabled', 'Employee ID', 'employee_no'),
                    $this->bypassTable('student', 'Student assistants with bypass enabled', 'Student ID', 'student_no'),
                    $this->bypassTable('securityMaintenance', 'Guard / Maintenance with bypass enabled', 'Personnel ID', 'personnel_no'),
                ])->visible(fn (): bool => $this->showBypassedPeople),
            ] : []),
        ]);
    }

    private function bypassTable(string $owner, string $heading, string $idLabel, string $idField): Section
    {
        return Section::make($heading)->schema([
            RepeatableEntry::make('bypassed_'.$owner)->hiddenLabel()->placeholder('No bypasses enabled.')
                ->state(fn (): array => $this->bypassedPeople($owner, $idField))
                ->table([TableColumn::make($idLabel), TableColumn::make('Name')])
                ->schema([TextEntry::make('number'), TextEntry::make('name')]),
        ]);
    }

    /** @return list<array{number: string, name: string}> */
    private function bypassedPeople(string $owner, string $idField): array
    {
        abort_unless($this->screen === 'bypass' && static::canAccessScreen('bypass'), 403);

        return BiometricEnrollment::query()
            ->where('fingerprint_bypass', true)
            ->whereNotNull($owner === 'securityMaintenance' ? 'security_maintenance_id' : $owner.'_id')
            ->with("{$owner}:id,{$idField},first_name,middle_name,last_name,suffix")
            ->get(['employee_id', 'student_id', 'security_maintenance_id'])
            ->map(fn (BiometricEnrollment $enrollment): Employee|SecurityMaintenancePerson|Student|null => $enrollment->person())
            ->filter()
            ->sortBy([['last_name', 'asc'], ['first_name', 'asc']])
            ->map(fn (Employee|SecurityMaintenancePerson|Student $person): array => ['number' => $person->{$idField}, 'name' => $person->full_name])
            ->values()->all();
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->columns(['default' => 1, 'md' => 2])->components([
            Select::make('person_type')->label('Person type')->required()->options([
                'employee' => 'Employee',
                'student-assistant' => 'Student',
                'security-maintenance' => 'Guard / Maintenance',
            ])->live()->afterStateUpdated(function (Set $set): void {
                $this->showCardNumber = false;
                $set('person_id', null);
                $set('card_code', null);
            }),
            Select::make('person_id')->label(fn (Get $get): string => match ($get('person_type')) {
                'employee' => 'Employee',
                'security-maintenance' => 'Guard / Maintenance',
                default => 'Student assistant',
            })
                ->placeholder('Search by ID or name')->required()->searchable()->live()
                ->getSearchResultsUsing(fn (string $search, Get $get): array => $this->personOptions($get('person_type'), $search))
                ->getOptionLabelUsing(function (mixed $value, Get $get): ?string {
                    $person = $this->findPerson($get('person_type'), $value);

                    return $person ? $this->personLabel($person) : null;
                })
                ->afterStateUpdated(function (Set $set): void {
                    $this->showCardNumber = false;
                    $set('card_code', null);
                }),
            TextInput::make('card_code')->label('RFID card')->required()->password()->maxLength(64)->trim()
                ->autocomplete(false)->visible(fn (): bool => $this->screen === 'rfid')
                ->helperText('Tap the card into this field, then select Save RFID card.')
                ->columnSpanFull(),
        ]);
    }

    protected function getHeaderActions(): array
    {
        if ($this->screen === 'rfid') {
            return [
                Action::make('assignCard')->label('Save RFID card')->action(fn () => $this->saveCredential()),
                Action::make('removeCard')->label('Remove RFID card')->color('danger')
                    ->visible(fn (): bool => (bool) $this->enrollment?->hasCard())->requiresConfirmation()
                    ->modalDescription('This releases the card for reassignment and clears any fingerprint bypass for this person.')
                    ->action(fn () => $this->removeCredential()),
            ];
        }

        if ($this->screen === 'bypass') {
            return [
                Action::make('enableBypass')->label('Enable bypass')
                    ->visible(fn (): bool => ! $this->enrollment?->fingerprint_bypass)
                    ->disabled(fn (): bool => ! $this->enrollment?->hasCard())
                    ->action(fn () => $this->changeBypass(true)),
                Action::make('removeBypass')->label('Remove bypass')->color('gray')
                    ->visible(fn (): bool => (bool) $this->enrollment?->fingerprint_bypass)
                    ->action(fn () => $this->changeBypass(false)),
            ];
        }

        return [
            Action::make('enrollFingerprint')->label('Scan and save fingerprint')
                ->disabled(fn (): bool => ! $this->onWorkstation())->action(fn () => $this->saveCredential()),
            Action::make('removeFingerprint')->label('Remove fingerprint')->color('danger')
                ->visible(fn (): bool => (bool) $this->enrollment?->hasFingerprint())->requiresConfirmation()
                ->modalDescription(fn (): string => $this->enrollment?->fingerprint_bypass
                    ? 'The active bypass will continue to allow attendance by RFID.'
                    : 'Attendance will require a new fingerprint enrollment for this person.')
                ->action(fn () => $this->removeCredential()),
        ];
    }

    #[Computed]
    public function person(): Employee|SecurityMaintenancePerson|Student|null
    {
        return $this->findPerson($this->data['person_type'] ?? null, $this->data['person_id'] ?? null);
    }

    #[Computed]
    public function enrollment(): ?BiometricEnrollment
    {
        return $this->person ? app(BiometricEnrollmentService::class)->enrollmentFor($this->person) : null;
    }

    private function assignedCardDisplay(): ?string
    {
        $enrollment = $this->enrollment;
        if (! $enrollment?->hasCard()) {
            return null;
        }

        $showNumber = $this->screen === 'rfid' && $this->showCardNumber;

        return ($showNumber ? $enrollment->card_number : null) ?? 'Ending in '.$enrollment->card_suffix;
    }

    private function saveCredential(): void
    {
        $assigningCard = $this->screen === 'rfid';
        abort_unless(static::canAccessScreen($this->screen) && ($assigningCard || $this->onWorkstation()), 403);
        $data = $this->form->getState();
        $person = $this->findPerson($data['person_type'], $data['person_id']);
        if ($person === null) {
            throw ValidationException::withMessages(['data.person_id' => 'Select an active person.']);
        }

        $service = app(BiometricEnrollmentService::class);
        try {
            if ($assigningCard) {
                $service->assignCard($person, $data['card_code']);
            } else {
                $service->enrollFingerprint($person);
            }
        } catch (ValidationException $exception) {
            if (! $assigningCard && isset($exception->errors()['card_code'])) {
                Notification::make()->danger()->title($exception->getMessage())->send();

                return;
            }

            $errors = collect($exception->errors())->mapWithKeys(fn (array $messages, string $field): array => ['data.'.$field => $messages]);

            throw ValidationException::withMessages($errors->all());
        }

        $this->showCardNumber = false;
        $this->data['card_code'] = null;
        unset($this->enrollment);
        Notification::make()->success()->title($assigningCard ? 'RFID card assigned' : 'Fingerprint enrolled')->send();
    }

    private function removeCredential(): void
    {
        abort_unless(static::canAccessScreen($this->screen), 403);
        $person = $this->person;
        abort_unless($person !== null, 404);

        $service = app(BiometricEnrollmentService::class);
        $assigningCard = $this->screen === 'rfid';
        if ($assigningCard) {
            $service->removeCard($person);
        } else {
            $service->removeFingerprint($person);
        }

        $this->showCardNumber = false;
        $this->data['card_code'] = null;
        unset($this->enrollment);
        Notification::make()->success()->title($assigningCard ? 'RFID card removed' : 'Fingerprint removed')->send();
    }

    private function onWorkstation(): bool
    {
        return FutronicScanner::isLocalWorkstation(request()->server('REMOTE_ADDR'));
    }

    private function changeBypass(bool $enabled): void
    {
        abort_unless($this->screen === 'bypass' && static::canAccessScreen('bypass'), 403);

        $person = $this->person;
        if ($person === null) {
            throw ValidationException::withMessages(['data.person_id' => 'Select an active person.']);
        }

        try {
            app(BiometricEnrollmentService::class)->setFingerprintBypass($person, $enabled);
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(['data.person_id' => $exception->getMessage()]);
        }

        unset($this->enrollment);
        Notification::make()->success()->title($enabled ? 'Fingerprint bypass enabled' : 'Fingerprint bypass removed')->send();
    }

    private function findPerson(?string $type, mixed $id): Employee|SecurityMaintenancePerson|Student|null
    {
        if ((! is_int($id) && ! is_string($id)) || ! ctype_digit((string) $id)) {
            return null;
        }

        return $this->people($type)?->find($id);
    }

    /** @return array<int, string> */
    private function personOptions(?string $type, string $search): array
    {
        $query = $this->people($type);
        if ($query === null) {
            return [];
        }

        $number = match ($type) {
            'employee' => 'employee_no',
            'security-maintenance' => 'personnel_no',
            default => 'student_no',
        };
        $like = '%'.trim($search).'%';

        return $query->where(fn (Builder $query) => $query->whereLike($number, $like)
            ->orWhereLike('first_name', $like)->orWhereLike('last_name', $like))
            ->orderBy('last_name')->orderBy('first_name')->limit(25)->get()
            ->mapWithKeys(fn (Employee|SecurityMaintenancePerson|Student $person): array => [$person->getKey() => $this->personLabel($person)])->all();
    }

    private function people(?string $type): ?Builder
    {
        return match ($type) {
            'employee' => Employee::query()->active(),
            'student-assistant' => Student::query()->active(),
            'security-maintenance' => SecurityMaintenancePerson::query()->active(),
            default => null,
        };
    }

    private function personLabel(Employee|SecurityMaintenancePerson|Student $person): string
    {
        $number = match (true) {
            $person instanceof Employee => $person->employee_no,
            $person instanceof SecurityMaintenancePerson => $person->personnel_no,
            default => $person->student_no,
        };

        return "{$number} — {$person->full_name}";
    }
}
