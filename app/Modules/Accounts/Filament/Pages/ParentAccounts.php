<?php

namespace App\Modules\Accounts\Filament\Pages;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Students\Models\Guardian;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Services\ParentPortalAccounts;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ParentAccounts extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $title = 'Parent Accounts';

    protected static bool $shouldRegisterNavigation = false;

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
                    ->state(fn (Guardian $record): array => $record->students->map(fn (Student $student): string => "{$student->student_no} · {$student->full_name}")->all())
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
            ->recordActions([
                Action::make('issueSetupLink')
                    ->label(fn (Guardian $record): string => $record->portal_username === null ? 'Set up account' : 'Issue setup link')
                    ->visible(fn (Guardian $record): bool => $record->portal_students_count > 0)
                    ->modalDescription('Share the private setup link directly with the parent or guardian. It expires after 48 hours. Issuing a new link signs out the existing account.')
                    ->fillForm(fn (Guardian $record): array => ['username' => $record->portal_username])
                    ->schema([
                        TextInput::make('username')->required()->trim()->maxLength(50)->regex('/\A[a-zA-Z0-9._-]+\z/')
                            ->helperText('Use letters, numbers, periods, underscores or hyphens.'),
                    ])
                    ->action(function (Guardian $record, array $data, ParentPortalAccounts $accounts): void {
                        abort_unless(static::canAccess(), 403);
                        $link = $accounts->issueSetupLink($record, $data['username']);
                        Notification::make()->success()->persistent()->title('Parent Portal setup link created')
                            ->body('Copy the private link below and share it directly with the parent or guardian.')
                            ->actions([Action::make('setupLink')->label('Parent Portal setup link')->url($link, shouldOpenInNewTab: true)])
                            ->send();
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
}
