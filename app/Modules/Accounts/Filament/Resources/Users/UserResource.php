<?php

namespace App\Modules\Accounts\Filament\Resources\Users;

use App\Models\User;
use App\Modules\Accounts\Filament\Pages\ApplicationFix;
use App\Modules\Accounts\Filament\Pages\ParentAccounts;
use App\Modules\Accounts\Filament\Pages\SetParameters;
use App\Modules\Accounts\Filament\Pages\SystemColorScheme;
use App\Modules\Accounts\Filament\SystemAdministrationMenu;
use App\Modules\Accounts\Services\AccountService;
use App\Modules\Accounts\Support\ChecksPageAccess;
use App\Modules\Accounts\Support\PageAccess;
use App\Modules\HR\Filament\Pages\BiometricEnrollmentPage;
use App\Modules\HR\Filament\Resources\Employees\Pages\CreatePersonnelProfile;
use App\Modules\HR\Models\Employee;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use UnitEnum;

/** Staff login accounts: username, roles, linked employee, active flag. */
class UserResource extends Resource
{
    use ChecksPageAccess;

    protected static ?string $model = User::class;

    protected static string|UnitEnum|null $navigationGroup = SystemAdministrationMenu::GROUP;

    protected static ?string $navigationLabel = 'User accounts';

    protected static ?string $modelLabel = 'user account';

    protected static ?string $recordTitleAttribute = 'username';

    public static function registerNavigationItems(): void
    {
        if (static::canAccess() || CreatePersonnelProfile::canAccess() || BiometricEnrollmentPage::canAccess()
            || SystemColorScheme::canAccess() || SetParameters::canAccess() || ParentAccounts::canAccess()
            || SystemAdministrationMenu::canAccessOverridePages() || ApplicationFix::canAccess()
            || SystemAdministrationMenu::canAccessTrackingPages()) {
            Filament::getCurrentOrDefaultPanel()->navigationItems(static::getNavigationItems());
        }
    }

    public static function getNavigationItems(): array
    {
        return SystemAdministrationMenu::navigationItems();
    }

    /** @return array<int, string> employees without a login account (plus the one linked to $record) */
    private static function employeeOptions(?User $record): array
    {
        $linked = $record?->employee?->id;

        return Employee::query()
            ->where(fn ($query) => $query->whereNull('user_id')->when($linked, fn ($query, $id) => $query->orWhere('id', $id)))
            ->orderBy('last_name')->orderBy('first_name')
            ->get()
            ->mapWithKeys(fn (Employee $e) => [$e->id => "{$e->full_name} ({$e->employee_no})"])
            ->all();
    }

    public static function form(Schema $schema): Schema
    {
        $service = app(AccountService::class);

        return $schema->columns(1)->components([
            Section::make('Account')
                ->columns(2)
                ->schema([
                    TextInput::make('username')
                        ->required()
                        ->alphaDash()
                        ->minLength(3)
                        ->maxLength(50)
                        ->unique(ignoreRecord: true)
                        ->helperText('Used to sign in. Letters, numbers, dashes and underscores.'),
                    TextInput::make('name')->label('Full name')->required()->maxLength(255)->hiddenOn('create'),
                    TextInput::make('email')->email()->maxLength(255)->unique(ignoreRecord: true)->placeholder('Optional'),
                    Select::make('employee_id')
                        ->label('HR employee record')
                        ->placeholder('None')
                        ->searchable()
                        ->options(fn (?User $record) => self::employeeOptions($record))
                        ->helperText('Uses the employee’s HR name and links their leave and class assignments.'),
                    Toggle::make('is_active')
                        ->label('Active (can sign in)')
                        ->default(true)
                        ->hiddenOn('create'),
                ]),
            Section::make('Password')
                ->columns(2)
                ->visibleOn('create')
                ->schema([
                    TextInput::make('password')
                        ->password()
                        ->revealable()
                        ->required()
                        ->rule(Password::min(8))
                        ->confirmed(),
                    TextInput::make('password_confirmation')->label('Confirm password')->password()->revealable()->required()->dehydrated(false),
                ]),
            Section::make('Roles')
                ->description('A role opens every page of its modules. Leave empty to give only the pages below.')
                ->columnSpanFull()
                ->collapsible()
                ->schema([
                    CheckboxList::make('roles')
                        ->hiddenLabel()
                        ->columns(2)
                        ->options(fn () => $service->assignableRoles(auth()->user()))
                        ->descriptions(AccountService::ROLE_DESCRIPTIONS),
                ]),
            Section::make('Module access')
                ->description('Select the pages this user may open. Dashboard, My Account, and personal Login Activity are available to signed-in staff.')
                ->columnSpanFull()
                ->columns(['default' => 1, 'md' => 2, 'xl' => 3])
                ->schema(fn () => self::pageCheckboxes($service)),
        ]);
    }

    /** Form field name for a page group, e.g. "Registrar setup" => "pages_registrar_setup". */
    public static function pageField(string $group): string
    {
        return 'pages_'.str($group)->slug('_')->value();
    }

    /**
     * Page keys ticked across all page-group checkbox lists.
     *
     * @return array<int, string>
     */
    public static function pagesFromForm(array $data): array
    {
        return collect(PageAccess::grouped())
            ->keys()
            ->flatMap(fn (string $group) => $data[self::pageField($group)] ?? [])
            ->values()
            ->all();
    }

    /** @return array<string, array<int, string>> form fields => ticked keys for the user's direct pages */
    public static function pagesToForm(array $pages): array
    {
        return collect(PageAccess::grouped())
            ->mapWithKeys(fn (array $options, string $group) => [self::pageField($group) => array_values(array_intersect(array_keys($options), $pages))])
            ->all();
    }

    /** @return array<int, CheckboxList> one checkbox list per navigation group */
    private static function pageCheckboxes(AccountService $service): array
    {
        $assignable = $service->assignablePages(auth()->user());

        return collect(PageAccess::grouped())
            ->map(fn (array $options, string $group) => array_intersect_key($options, $assignable))
            ->filter()
            ->map(fn (array $options, string $group) => CheckboxList::make(self::pageField($group))
                ->label($group)
                ->options($options)
                ->bulkToggleable()
                ->descriptions(function (?User $record) use ($options, $service) {
                    $fromRoles = $record ? $service->pagesFromRoles($record) : [];

                    return collect($options)
                        ->mapWithKeys(fn ($label, string $key) => [$key => isset($fromRoles[$key]) ? 'Also opened by role: '.implode(', ', $fromRoles[$key]) : null])
                        ->filter()
                        ->all();
                }))
            ->values()
            ->all();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['roles', 'employee', 'permissions']))
            ->defaultSort('username')
            ->columns([
                TextColumn::make('username')->searchable()->sortable()->weight('bold'),
                TextColumn::make('name')
                    ->label('Full name')
                    ->state(fn (User $record): string => $record->employee?->full_name ?? $record->name)
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        $name = "%{$search}%";

                        return $query->whereHas('employee', fn (Builder $employees): Builder => $employees
                            ->whereLike('first_name', $name)
                            ->orWhereLike('last_name', $name)
                            ->orWhereLike('middle_name', $name))
                            ->orWhere(fn (Builder $users): Builder => $users->whereDoesntHave('employee')->whereLike('name', $name));
                    })
                    ->sortable(query: function (Builder $query, string $direction): Builder {
                        $employee = Employee::query()->whereColumn('employees.user_id', 'users.id')->limit(1);
                        $lastName = (clone $employee)->select('last_name')->toBase();
                        $direction = $direction === 'desc' ? 'desc' : 'asc';

                        return $query->orderByRaw("LOWER(COALESCE(({$lastName->toSql()}), users.name)) {$direction}", $lastName->getBindings())
                            ->orderBy($employee->select('first_name'), $direction);
                    }),
                TextColumn::make('email')->searchable()->placeholder('-')->toggleable(),
                TextColumn::make('roles.name')
                    ->label('Roles')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => AccountService::roleLabel($state))
                    ->color(fn (string $state) => $state === 'super_admin' ? 'danger' : 'primary'),
                TextColumn::make('pages')
                    ->label('Pages given')
                    ->state(fn (User $record) => collect(PageAccess::pages())->only(app(AccountService::class)->pagesOf($record))->pluck(0)->all())
                    ->badge()
                    ->color('gray')
                    ->limitList(3)
                    ->expandableLimitedList()
                    ->placeholder('-'),
                TextColumn::make('employee.employee_no')->label('Employee no.')->placeholder('-')->toggleable(),
                IconColumn::make('is_active')->label('Active')->boolean(),
                TextColumn::make('last_login_at')->label('Last sign-in')->since()->placeholder('Never')->sortable(),
            ])
            ->filters([
                SelectFilter::make('roles')
                    ->relationship('roles', 'name')
                    ->getOptionLabelFromRecordUsing(fn (Role $record) => AccountService::roleLabel($record->name))
                    ->preload(),
                TernaryFilter::make('is_active')->label('Active'),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('resetPassword')
                    ->label('Reset password')
                    ->icon(Heroicon::OutlinedKey)
                    ->color('gray')
                    ->visible(fn (User $record) => auth()->user()->can('update', $record))
                    ->modalDescription(fn (User $record) => "Set a new password for {$record->username}. Tell the user, and ask them to change it under their profile.")
                    ->schema([
                        TextInput::make('password')->label('New password')->password()->revealable()->required()->rule(Password::min(8))->confirmed(),
                        TextInput::make('password_confirmation')->label('Confirm new password')->password()->revealable()->required()->dehydrated(false),
                    ])
                    ->action(function (User $record, array $data) {
                        app(AccountService::class)->resetPassword($record, $data['password']);
                        Notification::make()->success()->title("Password reset for {$record->username}")->send();
                    }),
                Action::make('toggleActive')
                    ->label(fn (User $record) => $record->is_active ? 'Deactivate' : 'Activate')
                    ->icon(fn (User $record) => $record->is_active ? Heroicon::OutlinedNoSymbol : Heroicon::OutlinedCheckCircle)
                    ->color(fn (User $record) => $record->is_active ? 'danger' : 'success')
                    ->visible(fn (User $record) => auth()->user()->can('update', $record) && ! $record->is(auth()->user()))
                    ->requiresConfirmation()
                    ->modalDescription(fn (User $record) => $record->is_active
                        ? "{$record->username} will no longer be able to sign in. The account and its history are kept."
                        : "{$record->username} will be able to sign in again.")
                    ->action(function (User $record, Action $action) {
                        try {
                            app(AccountService::class)->setActive(auth()->user(), $record, ! $record->is_active);
                        } catch (ValidationException $e) {
                            Notification::make()->danger()->title('Not changed')->body(collect($e->errors())->flatten()->first())->send();
                            $action->halt();
                        }
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListUsers::route('/'),
            'create' => Pages\CreateUser::route('/create'),
            'edit' => Pages\EditUser::route('/{record}/edit'),
        ];
    }
}
