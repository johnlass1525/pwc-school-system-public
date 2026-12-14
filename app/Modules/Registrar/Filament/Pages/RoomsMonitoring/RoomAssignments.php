<?php

namespace App\Modules\Registrar\Filament\Pages\RoomsMonitoring;

use App\Modules\Registrar\Filament\Pages\Reports\EnrollmentReport;
use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Models\Room;
use App\Modules\Registrar\Services\ClassScheduleService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * Rooms Monitoring > Assignments: the classes of the semester with their room; Assign room sets or changes it (rooms
 * for subject assignment only, refused when the room already has a class then). Filter by building, room or
 * classes without a room.
 */
class RoomAssignments extends EnrollmentReport
{
    protected static ?string $navigationParentItem = 'Rooms Monitoring';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Assignments';

    protected static ?string $title = 'Room assignments';

    protected static ?string $slug = 'rooms-monitoring/assignments';

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => ClassSchedule::query()->with(['subject', 'section', 'room', 'instructor', 'term']))
            ->defaultSort(fn (Builder $query) => $query->orderBy('room_id')->orderBy('time_from'))
            ->columns([
                TextColumn::make('room.code')->label('Room')->placeholder('TBA')->weight('bold')->sortable()
                    ->description(fn (ClassSchedule $record) => collect([$record->room?->building, $record->room?->floor])->filter()->implode(', ') ?: null),
                TextColumn::make('subject.code')->label('Subject')->searchable()->description(fn (ClassSchedule $record) => $record->subject?->name),
                TextColumn::make('section.name')->label('Section')->searchable(),
                TextColumn::make('schedule_text')->label('Schedule'),
                TextColumn::make('instructor.full_name')->label('Instructor')->placeholder('TBA'),
                TextColumn::make('term.name')->label('School year / semester')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                static::schoolYearFilter('term'),
                static::semesterFilter('term'),
                SelectFilter::make('building')->label('Building')
                    ->options(fn () => Room::query()->whereNotNull('building')->distinct()->orderBy('building')->pluck('building', 'building')->all())
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($q, $b) => $q->whereHas('room', fn ($r) => $r->where('building', $b)))),
                SelectFilter::make('room_id')->label('Room')->searchable()
                    ->options(fn () => Room::query()->orderBy('code')->pluck('code', 'id')->all()),
                TernaryFilter::make('has_room')->label('Room assigned')->trueLabel('With room')->falseLabel('Without room (TBA)')
                    ->queries(true: fn (Builder $q) => $q->whereNotNull('room_id'), false: fn (Builder $q) => $q->whereNull('room_id')),
            ])
            ->recordActions([
                Action::make('assignRoom')->label('Assign room')->icon('heroicon-o-home-modern')
                    ->visible(fn () => (bool) auth()->user()?->can('registrar.setup'))
                    ->fillForm(fn (ClassSchedule $record) => ['room_id' => $record->room_id])
                    ->schema([
                        Select::make('room_id')->label('Room')->placeholder('TBA (no room)')->searchable()
                            ->options(fn () => Room::query()->assignable()->orderBy('building')->orderBy('code')->get()->mapWithKeys(fn (Room $r) => [$r->id => $r->label])->all()),
                    ])
                    ->action(function (ClassSchedule $record, array $data, Action $action) {
                        try {
                            app(ClassScheduleService::class)->save([...$record->only($record->getFillable()), 'room_id' => $data['room_id'] ?: null], $record);
                        } catch (ValidationException $e) {
                            Notification::make()->danger()->title('Room not assigned')->body(collect($e->errors())->flatten()->implode(' '))->send();
                            $action->halt();
                        }
                        Notification::make()->success()->title('Room assigned')->send();
                    }),
            ]);
    }
}
