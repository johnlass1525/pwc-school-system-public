<?php

namespace App\Modules\HR\Filament\Resources\Employees\RelationManagers;

use App\Modules\HR\Enums\EmploymentStatus;
use App\Modules\HR\Enums\PayBasis;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\EmploymentContract;
use App\Modules\HR\Models\Position;
use App\Modules\HR\Services\EmployeeService;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/** Contract history. Pay rates are visible to HR (hr.manage) only. */
class ContractsRelationManager extends RelationManager
{
    protected static string $relationship = 'contracts';

    protected static ?string $title = 'Contracts';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return (bool) auth()->user()?->can('hr.manage');
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        // Only the dates and notes can be corrected; a change of position or pay is a new contract.
        return $schema->columns(2)->components([
            DatePicker::make('starts_on')->label('Starts on')->required()
                ->helperText('On or after the hire date, between the contracts before and after it.'),
            DatePicker::make('ends_on')->label('Ends on')->afterOrEqual('starts_on')->helperText('Leave empty if open-ended (or to end it the day before the next contract).'),
            TextInput::make('notes')->maxLength(255)->columnSpanFull(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('position'))
            ->defaultSort('starts_on', 'desc')
            ->paginated(false)
            ->columns([
                TextColumn::make('starts_on')->date(),
                TextColumn::make('ends_on')->date()->placeholder('Open-ended'),
                TextColumn::make('position.title')->label('Position')->placeholder('-'),
                TextColumn::make('employment_status')->label('Status')->badge(),
                TextColumn::make('pay_basis'),
                TextColumn::make('rate')->money('PHP'),
                TextColumn::make('notes')->placeholder('-')->limit(40),
            ])
            ->headerActions([
                Action::make('newContract')
                    ->label('New contract')
                    ->icon(Heroicon::OutlinedPlus)
                    ->modalDescription('Record a first contract, renewal, regularization, promotion or pay change. An overlapping previous contract ends the day before this one starts.')
                    ->schema([
                        Select::make('position_id')->label('Position')
                            ->options(fn () => Position::query()->orderBy('title')->pluck('title', 'id'))
                            ->default(fn () => $this->getOwnerRecord()->position_id)->required(),
                        Select::make('employment_status')->label('Status')->required()
                            ->options(collect(EmploymentStatus::active())->mapWithKeys(fn ($s) => [$s->value => $s->getLabel()])),
                        DatePicker::make('starts_on')->required()->default(fn () => $this->getOwnerRecord()->contracts()->exists()
                            ? today()
                            : $this->getOwnerRecord()->date_hired),
                        DatePicker::make('ends_on')->afterOrEqual('starts_on')
                            ->default(fn (): mixed => $this->getOwnerRecord()->contracts()->exists()
                                ? null
                                : $this->getOwnerRecord()->planned_contract_end)
                            ->helperText('Leave empty if open-ended.'),
                        Select::make('pay_basis')->options(PayBasis::class)->required()
                            ->default(fn () => $this->getOwnerRecord()->currentContract?->pay_basis?->value ?? PayBasis::Monthly->value),
                        TextInput::make('rate')->numeric()->minValue(0)->prefix('₱')->required(),
                        TextInput::make('notes')->maxLength(255)->placeholder('e.g. Regularization, salary adjustment'),
                    ])
                    ->action(function (array $data, Action $action) {
                        /** @var Employee $employee */
                        $employee = $this->getOwnerRecord();
                        try {
                            app(EmployeeService::class)->addContract($employee, $data);
                        } catch (ValidationException $e) {
                            Notification::make()->danger()->title('Contract not saved')->body(collect($e->errors())->flatten()->first())->send();
                            $action->halt();
                        }
                        Notification::make()->success()->title('Contract added')->send();
                    }),
            ])
            ->recordActions([
                EditAction::make()->label('Correct')
                    ->modalDescription('Correct the dates or notes. A contract before it that would overlap ends the day before; position and pay changes are a new contract.')
                    ->using(function (EmploymentContract $record, array $data, EditAction $action): EmploymentContract {
                        try {
                            return app(EmployeeService::class)->correctContract($record, $data);
                        } catch (ValidationException $e) {
                            Notification::make()->danger()->title('Contract not corrected')->body(collect($e->errors())->flatten()->first())->send();
                            $action->halt();
                        }
                    }),
            ]);
    }
}
