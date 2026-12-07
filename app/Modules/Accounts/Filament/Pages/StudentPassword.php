<?php

namespace App\Modules\Accounts\Filament\Pages;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Services\StudentPortalAccounts;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;

class StudentPassword extends Page
{
    protected static ?string $title = 'Student Password';

    protected static ?string $slug = 'student-password';

    protected static bool $shouldRegisterNavigation = false;

    /** @var array<string, mixed> */
    public array $data = [];

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class);
    }

    public function mount(): void
    {
        $this->form->fill(['student_id' => request()->integer('student') ?: null]);
    }

    public function hydrate(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Select::make('student_id')->label('Student ID')->placeholder('Search by student ID or name')->searchable()->live()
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
                TextEntry::make('password_status')->label('Password status')->state(fn (): string => $this->passwordStatus())
                    ->helperText(fn (): ?string => $this->student?->portal_requires_setup ? "Temporary password {$this->student->student_no}" : null),
                Actions::make([
                    Action::make('resetPassword')->label('Reset password')->requiresConfirmation()
                        ->modalDescription('The student ID becomes the temporary password. Approve the student’s setup session after they sign in.')
                        ->action(function (StudentPortalAccounts $accounts): void {
                            $accounts->resetPassword($this->selectedStudent());
                            unset($this->student);
                            Notification::make()->success()->title('Student password reset')->send();
                        }),
                    Action::make('approveSetup')->label('Approve setup')
                        ->visible(fn (): bool => (bool) $this->student?->portal_setup_requires_approval)
                        ->modalDescription('Verify the student’s identity and enter the reference shown on their setup screen.')
                        ->schema([TextInput::make('reference')->label('Setup reference')->required()->length(10)])
                        ->action(function (StudentPortalAccounts $accounts, array $data, Schema $schema): void {
                            if (! $accounts->approveResetSetup($this->selectedStudent(), $data['reference'])) {
                                throw ValidationException::withMessages([
                                    $schema->getStatePath().'.reference' => 'No active setup request matches this student and reference.',
                                ]);
                            }
                            Notification::make()->success()->title('Student setup approved')->send();
                        }),
                ])->key('passwordActions'),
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
                            unset($this->student);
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

    private function selectedStudent(): Student
    {
        abort_unless(static::canAccess(), 403);
        abort_if($this->student === null, 404);

        return $this->student;
    }

    private function passwordStatus(): string
    {
        $student = $this->student;
        if ($student && app(StudentPortalAccounts::class)->hasDefaultCredentials($student)) {
            return 'Default account · New credentials required';
        }
        if ($student?->portal_requires_setup) {
            return 'Default password · New credentials required';
        }

        return filled($student?->getAuthPassword()) ? 'Personal password set' : 'No portal password';
    }
}
