<?php

namespace App\Modules\Registrar\Filament\Resources\RoomReservations;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Models\Room;
use App\Modules\Registrar\Models\RoomReservation;
use App\Modules\Registrar\Services\RoomReservationService;
use App\Support\Filament\InSidebarSection;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Rooms Monitoring > Reserve Room (for Activity): rooms reserved for activities on a date and time. Saving is refused
 * when the room already has a class (the class program of the semester the date falls in) or another reservation
 * then (RoomReservationService). Reservations are cancelled, not deleted.
 */
class RoomReservationResource extends Resource
{
    use InSidebarSection;

    protected static ?string $model = RoomReservation::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendar;

    protected static string|UnitEnum|null $navigationGroup = 'Enrollment';

    protected static ?string $navigationParentItem = 'Rooms Monitoring';

    protected static ?string $navigationLabel = 'Reserve Room (for Activity)';

    protected static ?string $modelLabel = 'room reservation';

    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'rooms-monitoring/reservations';

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class) && (bool) auth()->user()?->can('registrar.view');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(['default' => 1, 'md' => 2])->components([
            Select::make('room_id')->label('Room')->required()->searchable()->columnSpanFull()
                ->options(fn () => Room::query()->where('is_active', true)->orderBy('building')->orderBy('code')->get()->mapWithKeys(fn (Room $r) => [$r->id => $r->label])->all()),
            TextInput::make('activity')->label('Activity')->required()->maxLength(255)->columnSpanFull(),
            DatePicker::make('reserved_on')->label('Date')->required()->default(today()),
            TextInput::make('requested_by')->label('Requested by (person / office)')->maxLength(255),
            TimePicker::make('time_from')->label('From')->required()->seconds(false),
            TimePicker::make('time_to')->label('To')->required()->seconds(false)->after('time_from'),
            TextInput::make('remarks')->label('Remarks')->maxLength(255)->columnSpanFull(),
        ]);
    }

    /** Save through the conflict check. */
    public static function saveReservation(array $data, ?RoomReservation $reservation = null): Model
    {
        return app(RoomReservationService::class)->save($data, $reservation);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort(fn (Builder $query) => $query->orderByDesc('reserved_on')->orderBy('time_from'))
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['room', 'reserver']))
            ->columns([
                TextColumn::make('reserved_on')->label('Date')->date('D, M j, Y')->sortable(),
                TextColumn::make('time')->label('Time')
                    ->state(fn (RoomReservation $record) => ClassSchedule::formatTime($record->time_from).' - '.ClassSchedule::formatTime($record->time_to)),
                TextColumn::make('room.code')->label('Room')->weight('bold')->searchable()
                    ->description(fn (RoomReservation $record) => collect([$record->room?->building, $record->room?->floor])->filter()->implode(', ') ?: null),
                TextColumn::make('activity')->searchable()->wrap(),
                TextColumn::make('requested_by')->label('Requested by')->searchable()->placeholder('-'),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn (string $state) => ucfirst($state))
                    ->color(fn (string $state) => $state === RoomReservation::RESERVED ? 'success' : 'gray'),
                TextColumn::make('reserver.name')->label('Reserved by')->placeholder('-')->toggleable(),
                TextColumn::make('remarks')->placeholder('-')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('room_id')->label('Room')->searchable()->options(fn () => Room::query()->orderBy('code')->pluck('code', 'id')->all()),
                TernaryFilter::make('upcoming')->label('Date')->trueLabel('Today and later')->falseLabel('Past')->default(true)
                    ->queries(true: fn (Builder $q) => $q->whereDate('reserved_on', '>=', today()), false: fn (Builder $q) => $q->whereDate('reserved_on', '<', today())),
                SelectFilter::make('status')->options([RoomReservation::RESERVED => 'Reserved', RoomReservation::CANCELLED => 'Cancelled'])->default(RoomReservation::RESERVED),
            ])
            ->recordActions([
                EditAction::make()->visible(fn (RoomReservation $record) => $record->status === RoomReservation::RESERVED)
                    ->using(fn (RoomReservation $record, array $data) => self::saveReservation($data, $record)),
                Action::make('cancel')->label('Cancel')->icon('heroicon-o-x-circle')->color('danger')->requiresConfirmation()
                    ->modalHeading('Cancel this reservation?')
                    ->visible(fn (RoomReservation $record) => $record->status === RoomReservation::RESERVED)
                    ->action(fn (RoomReservation $record) => app(RoomReservationService::class)->cancel($record)),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageRoomReservations::route('/')];
    }
}
