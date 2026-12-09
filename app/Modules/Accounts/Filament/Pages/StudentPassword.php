<?php

namespace App\Modules\Accounts\Filament\Pages;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Students\Enums\StudentStatus;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Services\StudentPortalAccounts;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;

class StudentPassword extends Page
{
    protected static ?string $title = 'Student Password';

    protected static ?string $slug = 'student-password';

    protected static bool $shouldRegisterNavigation = false;

    /** @var array<string, mixed> */
    public array $data = [];

    #[Url(as: 'student')]
    public int|string|null $studentId = null;

    public bool $allowCredentialSetup = false;

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class);
    }

    public function mount(): void
    {
        $this->form->fill(['student_id' => $this->studentId]);
        $this->refreshSelectedStudent();
    }

    public function hydrate(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Select::make('student_id')->label('Student ID')->placeholder('Search by student ID or name')->searchable()->live()
                ->afterStateUpdated(fn () => $this->refreshSelectedStudent())
                ->getSearchResultsUsing(function (string $search): array {
                    $pattern = '%'.addcslashes(trim($search), '\\%_').'%';

                    return Student::query()->where(fn (Builder $students) => $students
                        ->whereLike('student_no', $pattern)->orWhereLike('last_name', $pattern)->orWhereLike('first_name', $pattern))
                        ->orderBy('last_name')->orderBy('first_name')->limit(25)->get()
                        ->mapWithKeys(fn (Student $student): array => [$student->id => "{$student->student_no} · {$student->full_name}"])->all();
                })
                ->getOptionLabelUsing(function (mixed $value): ?string {
                    $id = filter_var($value, FILTER_VALIDATE_INT);
                    $student = $id ? Student::query()->find($id) : null;

                    return $student ? "{$student->student_no} · {$student->full_name}" : null;
                }),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Find a student')->schema([EmbeddedSchema::make('form')]),
            Section::make('Student account')->visible(fn (): bool => $this->student !== null)->columns(2)->schema([
                TextEntry::make('student_name')->label('Student Name')->state(fn (): ?string => $this->student?->full_name)->columnSpanFull(),
                TextEntry::make('password_status')->label('Password status')->state(fn (StudentPortalAccounts $accounts): string => $this->passwordStatus($accounts))
                    ->helperText(fn (): ?string => $this->passwordHint()),
                Actions::make([
                    Action::make('resetPassword')->label('Reset password')->requiresConfirmation()
                        ->modalDescription('Issue a six-digit temporary password. Share it directly with the student so they can sign in and choose new credentials.')
                        ->action(function (StudentPortalAccounts $accounts): void {
                            $accounts->resetPassword($this->selectedStudent());
                            $this->refreshSelectedStudent();
                            Notification::make()->success()->title('Student password reset')->send();
                        }),
                ])->key('passwordActions'),
                Toggle::make('allowCredentialSetup')->label('Allow username and password setup')->live()->columnSpanFull()
                    ->helperText('Students use a private setup link from the school.')
                    ->visible(fn (StudentPortalAccounts $accounts): bool => $this->student?->status === StudentStatus::Active
                        && $accounts->hasDefaultCredentials($this->student))
                    ->afterStateUpdated(function (bool $state, StudentPortalAccounts $accounts): void {
                        $link = $accounts->setCredentialSetupAllowed($this->selectedStudent(), $state);
                        $this->refreshSelectedStudent();

                        $notification = Notification::make()->success()
                            ->title($state ? 'Credential setup allowed' : 'Credential setup paused');
                        if ($link !== null) {
                            $notification->persistent()->body('Share the private setup link directly with the student.')
                                ->actions([Action::make('setupLink')->label('Student Portal setup link')->url($link, shouldOpenInNewTab: true)]);
                        }
                        $notification->send();
                    }),
                TextEntry::make('retry_count')->label('Number of retries')->state(fn (): int => $this->student?->portal_failed_attempts ?? 0),
                Actions::make([
                    Action::make('resetRetries')->label('Reset number of retries')->requiresConfirmation()
                        ->action(function (StudentPortalAccounts $accounts): void {
                            $accounts->resetRetries($this->selectedStudent());
                            unset($this->student);
                            Notification::make()->success()->title('Retry count reset')->send();
                        }),
                ])->key('retryActions'),
                TextEntry::make('login_id')->label('Username / Login ID')->state(fn (): ?string => $this->student?->portalLoginId()),
                Actions::make([
                    Action::make('resetLoginId')->label('Reset Login ID')->requiresConfirmation()
                        ->modalDescription('The student will sign in with their student ID and current password.')
                        ->action(function (StudentPortalAccounts $accounts): void {
                            $accounts->resetLoginId($this->selectedStudent());
                            $this->refreshSelectedStudent();
                            Notification::make()->success()->title('Login ID reset')->send();
                        }),
                ])->key('loginIdActions'),
            ]),
        ]);
    }

    #[Computed]
    public function student(): ?Student
    {
        $id = filter_var($this->data['student_id'] ?? null, FILTER_VALIDATE_INT);

        return $id ? Student::query()->find($id) : null;
    }

    private function refreshSelectedStudent(): void
    {
        unset($this->student);
        $student = $this->student;
        $this->studentId = $student?->id;
        $this->allowCredentialSetup = $student?->portal_requires_setup && ! $student->portal_setup_paused;
    }

    private function selectedStudent(): Student
    {
        abort_unless(static::canAccess(), 403);
        abort_if($this->student === null, 404);

        return $this->student;
    }

    private function passwordStatus(StudentPortalAccounts $accounts): string
    {
        $student = $this->student;
        if ($student && $accounts->hasDefaultCredentials($student)) {
            return 'Default account · New credentials required';
        }
        if ($student?->portal_requires_setup) {
            return match (true) {
                $student->portal_setup_code_hash !== null => 'Default password · New credentials required',
                $accounts->temporaryPasswordIsLocked($student) => 'Temporary password locked · Retry limit reached',
                $student->getAuthPassword() !== null => 'Temporary password · New credentials required',
                default => 'Password reset required',
            };
        }

        return filled($student?->getAuthPassword()) ? 'Personal password set' : 'No portal password';
    }

    private function passwordHint(): ?string
    {
        $student = $this->student;
        if (! $student?->portal_requires_setup) {
            return null;
        }

        $code = $student->portal_temporary_password;

        return match (true) {
            $student->portal_setup_code_hash !== null => "Initial password {$student->student_no}",
            $code !== null => "Temporary password {$code}",
            $student->getAuthPassword() !== null => 'Reset the password to display a new temporary code.',
            default => null,
        };
    }
}
