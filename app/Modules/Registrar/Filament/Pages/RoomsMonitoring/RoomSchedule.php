<?php

namespace App\Modules\Registrar\Filament\Pages\RoomsMonitoring;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Filament\Pages\Concerns\PrintsEnrollmentReport;
use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Models\Room;
use App\Modules\Registrar\Models\RoomReservation;
use App\Modules\Registrar\Models\SchoolYear;
use App\Modules\Registrar\Models\Term;
use App\Support\Filament\InSidebarSection;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Rooms Monitoring > View Room Schedule: pick a room, school year and semester to see its classes for each day of the
 * week (time, subject, section, instructor) and its upcoming reservations for activities. Print gives the schedule.
 */
class RoomSchedule extends Page
{
    use InSidebarSection;
    use PrintsEnrollmentReport {
        getHeaderActions as printHeaderActions;
    }

    protected static string|UnitEnum|null $navigationGroup = 'Enrollment';

    protected static ?string $navigationParentItem = 'Rooms Monitoring';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'View Room Schedule';

    protected static ?string $title = 'Room schedule';

    protected static ?string $slug = 'rooms-monitoring/schedule';

    protected string $view = 'registrar::room-schedule';

    #[Url(as: 'room')]
    public ?int $roomId = null;

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class) && (bool) auth()->user()?->can('registrar.view');
    }

    public function mount(): void
    {
        $term = Term::current();
        $this->form->fill([
            'room_id' => $this->roomId,
            'school_year_id' => $term?->school_year_id ?? SchoolYear::current()?->id,
            'term_type' => $term?->type?->value ?? TermType::FirstSemester->value,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make()->schema([
                Grid::make(['default' => 1, 'md' => 3])->schema([
                    Select::make('room_id')->label('Room')->searchable()->live()
                        ->options(fn () => Room::query()->orderBy('building')->orderBy('code')->get()->mapWithKeys(fn (Room $r) => [$r->id => $r->label])->all())
                        ->afterStateUpdated(fn ($state) => $this->roomId = $state ? (int) $state : null),
                    Select::make('school_year_id')->label('School year')->required()->live()
                        ->options(fn () => SchoolYear::query()->orderByDesc('starts_on')->pluck('name', 'id')->all()),
                    Select::make('term_type')->label('Term')->required()->live()->selectablePlaceholder(false)
                        ->options(collect(TermType::cases())->mapWithKeys(fn (TermType $t) => [$t->value => $t->getLabel()])->all()),
                ]),
            ]),
        ]);
    }

    public function room(): ?Room
    {
        return $this->roomId ? Room::query()->find($this->roomId) : null;
    }

    public function term(): ?Term
    {
        return Term::query()->where('school_year_id', $this->data['school_year_id'] ?? null)->where('type', $this->data['term_type'] ?? null)->first();
    }

    /** @return array<string, Collection<int, ClassSchedule>> day code => the room's classes that day, by time */
    public function week(): array
    {
        $room = $this->room();
        $term = $this->term();
        $classes = $room && $term
            ? ClassSchedule::query()->with(['subject', 'section', 'instructor'])->where('room_id', $room->id)->where('term_id', $term->id)->orderBy('time_from')->get()
            : collect();

        return collect(ClassSchedule::DAYS)->mapWithKeys(fn ($label, $day) => [$day => $classes->filter(fn (ClassSchedule $s) => in_array($day, $s->days ?? [], true))->values()])->all();
    }

    /** @return Collection<int, RoomReservation> the room's reservations from today on */
    public function reservations(): Collection
    {
        return $this->roomId
            ? RoomReservation::query()->active()->with('reserver')->where('room_id', $this->roomId)->whereDate('reserved_on', '>=', today())
                ->orderBy('reserved_on')->orderBy('time_from')->get()
            : collect();
    }

    protected function getHeaderActions(): array
    {
        return collect($this->printHeaderActions())->each(fn ($action) => $action->visible(fn () => $this->room() !== null))->all();
    }

    /** @return array<string, mixed> */
    protected function printPayload(): array
    {
        $room = $this->room();
        $rows = collect($this->week())->flatMap(fn (Collection $classes, string $day) => $classes->map(fn (ClassSchedule $s) => ['group' => ClassSchedule::DAYS[$day], 'cells' => [
            ClassSchedule::formatTime($s->time_from).' - '.ClassSchedule::formatTime($s->time_to), (string) $s->subject?->code, (string) $s->subject?->name,
            (string) $s->section?->name, (string) ($s->instructor?->full_name ?? 'TBA'),
        ]]))->values()->all();

        return [
            'subtitle' => collect([$room?->label, $this->term()?->name])->filter()->implode(' · '),
            'columns' => ['Time', 'Subject Code', 'Subject Title', 'Section', 'Instructor'],
            'rows' => $rows,
        ];
    }
}
