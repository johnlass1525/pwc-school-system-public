<?php

namespace App\Modules\Accounts\Filament\Resources\Users;

use App\Models\User;
use App\Modules\Accounts\Services\AccountService;
use App\Modules\HR\Models\Employee;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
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
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use UnitEnum;

/** Staff login accounts: username, roles, linked employee, active flag. */
class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserCircle;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?string $navigationLabel = 'User accounts';

    protected static ?string $modelLabel = 'user account';

    protected static ?int $navigationSort = 10;

    protected static ?string $recordTitleAttribute = 'username';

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
                    TextInput::make('name')->label('Full name')->required()->maxLength(255),
                    TextInput::make('email')->email()->maxLength(255)->unique(ignoreRecord: true)->placeholder('Optional'),
                    Select::make('employee_id')
                        ->label('HR employee record')
                        ->placeholder('None')
                        ->searchable()
                        ->options(fn (?User $record) => self::employeeOptions($record))
                        ->helperText('Links the account to the employee (filing own leave, class instructor).'),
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
                ->description('What the account can do. A user can have more than one role.')
                ->columnSpanFull()
                ->schema([
                    CheckboxList::make('roles')
                        ->hiddenLabel()
                        ->required()
                        ->columns(2)
                        ->options(fn () => $service->assignableRoles(auth()->user()))
                        ->descriptions(AccountService::ROLE_DESCRIPTIONS),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['roles', 'employee']))
            ->defaultSort('username')
            ->columns([
                TextColumn::make('username')->searchable()->sortable()->weight('bold'),
                TextColumn::make('name')->label('Full name')->searchable()->sortable(),
                TextColumn::make('email')->searchable()->placeholder('-')->toggleable(),
                TextColumn::make('roles.name')
                    ->label('Roles')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => AccountService::roleLabel($state))
                    ->color(fn (string $state) => $state === 'super_admin' ? 'danger' : 'primary'),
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
