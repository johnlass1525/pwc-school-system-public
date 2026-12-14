<?php

namespace App\Modules\Accounts\Filament\Pages;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Students\Enums\GuardianRelationship;
use App\Modules\Students\Models\Guardian;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Services\ParentPortalAccounts;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

class ParentAccounts extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $title = 'Parent Accounts';

    protected static bool $shouldRegisterNavigation = false;

    private const PROFILE_FIELDS = ['last_name', 'first_name', 'middle_name', 'contact_no', 'email', 'address', 'assigned_rfid'];

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class);
    }

    public function hydrate(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(Guardian::query()->with('students')->withCount('portalStudents')
                ->where(fn (Builder $query): Builder => $query->whereHas('students')->orWhereNotNull('portal_username')))
            ->defaultSort('last_name')
            ->columns([
                TextColumn::make('last_name')->label('Parent / guardian')
                    ->formatStateUsing(fn (Guardian $record): string => $record->full_name)
                    ->searchable(['last_name', 'first_name', 'email'])->sortable(),
                TextColumn::make('linked_students')->label('Linked students')
                    ->state(fn (Guardian $record): array => $record->students->map(fn (Student $student): string => "{$student->student_no} · {$student->full_name} ({$student->pivot->relationship->getLabel()})")->all())
                    ->listWithLineBreaks()->placeholder('—')
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereHas('students', fn (Builder $students): Builder => $students
                        ->whereLike('student_no', "%{$search}%")->orWhereLike('last_name', "%{$search}%")->orWhereLike('first_name', "%{$search}%"))),
                TextColumn::make('portal_username')->label('Username')->searchable()->placeholder('—'),
                TextColumn::make('status')->badge()->state(fn (Guardian $record): string => match (true) {
                    $record->portal_username === null => 'No account',
                    $record->portal_enabled => 'Active',
                    $record->portal_setup_expires_at?->isFuture() === true => 'Setup pending',
                    $record->portal_setup_expires_at !== null => 'Setup link expired',
                    default => 'Access revoked',
                }),
            ])
            ->headerActions([$this->registerAction()])
            ->recordActions([
                Action::make('editDetails')->label('Edit details')->modalWidth('3xl')
                    ->schema($this->profileFields())
                    ->fillForm(fn (Guardian $record): array => $record->only(self::PROFILE_FIELDS))
                    ->action(function (Guardian $record, array $data): void {
                        abort_unless(static::canAccess(), 403);
                        $record->update($data);
                        Notification::make()->success()->title('Guardian details updated')->send();
                    }),
                Action::make('linkStudents')->label('Link students')
                    ->schema([$this->studentLinksField()])
                    ->action(function (Guardian $record, array $data, ParentPortalAccounts $accounts): void {
                        $this->saveAccountChanges(fn () => $accounts->linkStudents($record, $data['students']));
                        Notification::make()->success()->title('Students linked')->send();
                    }),
                Action::make('issueSetupLink')
                    ->label(fn (Guardian $record): string => $record->portal_username === null ? 'Set up account' : 'Issue setup link')
                    ->visible(fn (Guardian $record): bool => $record->portal_students_count > 0)
                    ->modalDescription('Share the private setup link directly with the parent or guardian. It expires after 48 hours. Issuing a new link signs out the existing account.')
                    ->fillForm(fn (Guardian $record): array => ['username' => $record->portal_username])
                    ->schema([$this->usernameField()])
                    ->action(function (Guardian $record, array $data, ParentPortalAccounts $accounts): void {
                        $link = $this->saveAccountChanges(fn (): string => $accounts->issueSetupLink($record, $data['username']));
                        $this->notifySetupLink($link);
                    }),
                Action::make('revoke')->label('Revoke access')->color('danger')->requiresConfirmation()
                    ->visible(fn (Guardian $record): bool => $record->portal_enabled || $record->portal_setup_expires_at !== null)
                    ->action(function (Guardian $record, ParentPortalAccounts $accounts): void {
                        abort_unless(static::canAccess(), 403);
                        $accounts->revoke($record);
                        Notification::make()->success()->title('Parent Portal access revoked')->send();
                    }),
            ]);
    }

    private function registerAction(): Action
    {
        return Action::make('registerGuardian')->label('Register parent or guardian')->modalWidth('3xl')
            ->modalSubmitActionLabel('Create account')
            ->schema([
                ...$this->profileFields(),
                Section::make('Login information')->schema([$this->usernameField()])
                    ->description('The parent or guardian chooses a password through the private setup link.'),
                $this->studentLinksField(),
            ])
            ->action(function (array $data, ParentPortalAccounts $accounts): void {
                $profile = Arr::only($data, self::PROFILE_FIELDS);
                $link = $this->saveAccountChanges(fn (): string => $accounts->registerGuardian($profile, $data['username'], $data['students']));
                $this->notifySetupLink($link);
            });
    }

    /** @return list<Section> */
    private function profileFields(): array
    {
        return [
            Section::make('Name')->columns(3)->schema([
                TextInput::make('last_name')->required()->trim()->maxLength(100),
                TextInput::make('first_name')->required()->trim()->maxLength(100),
                TextInput::make('middle_name')->trim()->maxLength(100),
            ]),
            Section::make('Contact details')->columns(2)->schema([
                TextInput::make('contact_no')->label('Mobile number')->tel()->trim()->maxLength(30),
                TextInput::make('email')->email()->trim()->maxLength(255),
                Textarea::make('address')->label('Contact address')->trim()->maxLength(255)->rows(2)->columnSpanFull()
                    ->helperText('Include the house number, street, barangay, city or town, province, and ZIP code.'),
                TextInput::make('assigned_rfid')->label('Assigned RFID')->trim()->maxLength(64)
                    ->password()->revealable()->autocomplete(false)->helperText('Optional card reference.'),
            ]),
        ];
    }

    private function usernameField(): TextInput
    {
        return TextInput::make('username')->label('Login ID')->required()->trim()->maxLength(50)->regex('/\A[a-zA-Z0-9._-]+\z/')
            ->helperText('Use letters, numbers, periods, underscores or hyphens.');
    }

    private function studentLinksField(): Repeater
    {
        return Repeater::make('students')->label('Linked students')->required()->minItems(1)->defaultItems(1)
            ->addActionLabel('Add student')->reorderable(false)->columns(2)->schema([
                Select::make('student_id')->label('Student name or ID')->searchable()->required()->distinct()
                    ->getSearchResultsUsing(fn (string $search): array => $this->searchStudents($search))
                    ->getOptionLabelUsing(function (mixed $value): ?string {
                        $student = Student::query()->active()->find(filter_var($value, FILTER_VALIDATE_INT) ?: 0);

                        return $student ? "{$student->student_no} · {$student->full_name}" : null;
                    }),
                Select::make('relationship')->label('Relationship to student')->options(GuardianRelationship::class)->required(),
            ]);
    }

    /** @return array<int, string> */
    private function searchStudents(string $search): array
    {
        $terms = preg_split('/[\s,]+/u', trim($search), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return Student::query()->active()
            ->where(function (Builder $students) use ($search, $terms): void {
                $students->whereLike('student_no', '%'.trim($search).'%')
                    ->orWhere(function (Builder $names) use ($terms): void {
                        foreach ($terms as $term) {
                            $pattern = "%{$term}%";
                            $names->where(fn (Builder $name): Builder => $name->whereLike('first_name', $pattern)
                                ->orWhereLike('middle_name', $pattern)->orWhereLike('last_name', $pattern));
                        }
                    });
            })
            ->orderBy('last_name')->orderBy('first_name')->orderBy('id')->limit(25)->get()
            ->mapWithKeys(fn (Student $student): array => [$student->id => "{$student->student_no} · {$student->full_name}"])->all();
    }

    private function saveAccountChanges(Closure $save): mixed
    {
        abort_unless(static::canAccess(), 403);

        try {
            return $save();
        } catch (ValidationException $exception) {
            $path = $this->getMountedActionSchema()->getStatePath();
            throw ValidationException::withMessages(collect($exception->errors())
                ->mapWithKeys(fn (array $messages, string $field): array => ["{$path}.{$field}" => $messages])->all());
        }
    }

    private function notifySetupLink(string $link): void
    {
        Notification::make()->success()->persistent()->title('Parent Portal setup link created')
            ->body('Copy the private link below and share it directly with the parent or guardian.')
            ->actions([Action::make('setupLink')->label('Parent Portal setup link')->url($link, shouldOpenInNewTab: true)])
            ->send();
    }
}
