<?php

namespace App\Modules\HR\Filament\Pages;

use App\Modules\HR\Models\EmployeeOfficialBusiness;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

class OfficialBusiness extends EmployeeHistoryPage implements HasTable
{
    use InteractsWithTable;

    protected static ?string $title = 'Official Business';

    /** @var array<string, mixed> */
    public array $data = [];

    public function mount(): void
    {
        $this->clearEntry();
    }

    public function updatedEmployeeId(): void
    {
        unset($this->employee);
        $this->clearEntry();
        $this->resetTable();
    }

    public function entryForm(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make('New official business entry')
                ->columns(['default' => 1, 'md' => 2])->schema(self::entryFields()),
        ]);
    }

    protected function records(): array
    {
        return [
            Form::make([EmbeddedSchema::make('entryForm')])
                ->livewireSubmitHandler('saveEntry')
                ->footer([
                    Actions::make([
                        Action::make('saveEntry')->label('Save entry')->submit('saveEntry'),
                        Action::make('clearEntry')->label('Cancel')->color('gray')->action(fn () => $this->clearEntry()),
                    ])->key('entryActions'),
                ]),
            EmbeddedTable::make(),
        ];
    }

    public function saveEntry(): void
    {
        abort_unless(static::canAccess(), 403);
        Gate::authorize('create', EmployeeOfficialBusiness::class);
        $employee = $this->employee;
        abort_unless($employee !== null, 404);

        $employee->officialBusinessEntries()->create($this->entryForm->getState());
        $this->clearEntry();
        $this->resetPage();
        $this->flushCachedTableRecords();

        Notification::make()->success()->title('Official business entry saved')->send();
    }

    private function clearEntry(): void
    {
        $this->entryForm->fill([
            'starts_on' => today()->toDateString(),
            'is_partial_day' => false,
            'logout_verified' => false,
        ]);
        $this->resetValidation();
    }

    /** @return list<Component> */
    private static function entryFields(): array
    {
        $isPartialDay = fn (Get $get): bool => (bool) $get('is_partial_day');

        return [
            Textarea::make('purpose')->required()->trim()->maxLength(1000)->rows(3)->columnSpanFull(),
            TextInput::make('destination')->required()->trim()->maxLength(255)->columnSpanFull(),
            Checkbox::make('is_partial_day')->label('Official business lasts less than one day')
                ->helperText('Enter the departure and arrival times for a partial day.')
                ->default(false)->live()->columnSpanFull(),
            DatePicker::make('starts_on')->label(fn (Get $get): string => $get('is_partial_day') ? 'Date' : 'From date')
                ->required()->columnSpan(fn (Get $get): int|string => $get('is_partial_day') ? 'full' : 1),
            DatePicker::make('ends_on')->label('To date')->afterOrEqual('starts_on')
                ->helperText('Leave blank for a single day.')
                ->hidden($isPartialDay),
            TimePicker::make('departure_time')->label('Departure time')->seconds(false)
                ->visible($isPartialDay)->required()->rule('date_format:H:i,H:i:s'),
            TimePicker::make('arrival_time')->label('Arrival time')->seconds(false)->after('departure_time')
                ->visible($isPartialDay)->required()->rule('date_format:H:i,H:i:s'),
            Textarea::make('comments')->trim()->maxLength(3000)->rows(3)->columnSpanFull(),
            Checkbox::make('logout_verified')->label('Logout is verified')->default(false)->columnSpanFull(),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Official business entries')
            ->query(fn (): Builder => EmployeeOfficialBusiness::query()
                ->where('employee_id', static::canAccess() ? $this->employee?->getKey() : null))
            ->defaultSort('starts_on', 'desc')
            ->columns([
                TextColumn::make('starts_on')->label('OB date')->sortable()
                    ->formatStateUsing(fn (EmployeeOfficialBusiness $record): string => $record->dateLabel())
                    ->description(fn (EmployeeOfficialBusiness $record): ?string => $record->timeLabel()),
                TextColumn::make('duration')->label('OB duration')
                    ->state(fn (EmployeeOfficialBusiness $record): string => $record->durationLabel()),
                TextColumn::make('purpose')->wrap(),
                TextColumn::make('destination')->wrap(),
                TextColumn::make('comments')->wrap()->placeholder('—'),
                IconColumn::make('logout_verified')->label('Logout verified')->boolean(),
            ])
            ->recordActions([
                EditAction::make()->schema(fn (Schema $schema): Schema => $schema->columns(2)->components(self::entryFields()))
                    ->authorize(fn (EmployeeOfficialBusiness $record): bool => static::canAccess() && Gate::allows('update', $record)),
                DeleteAction::make()
                    ->authorize(fn (EmployeeOfficialBusiness $record): bool => static::canAccess() && Gate::allows('delete', $record)),
            ]);
    }
}
