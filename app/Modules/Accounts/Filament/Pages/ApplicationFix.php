<?php

namespace App\Modules\Accounts\Filament\Pages;

use App\Modules\Accounts\Enums\ApplicationFixScreen;
use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Registrar\Filament\Pages\ClassPrograms;
use App\Modules\Registrar\Filament\Pages\RoomsMonitoring\RoomAssignments;
use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Models\Term;
use App\Modules\Registrar\Services\ClassScheduleChecks;
use App\Support\Forms\YearSemesterPicker;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Locked;

class ApplicationFix extends Page implements HasTable
{
    use InteractsWithTable;

    protected static bool $shouldRegisterNavigation = false;

    #[Locked]
    public ApplicationFixScreen $screen = ApplicationFixScreen::MissingRoom;

    /** @var array<string, mixed> */
    public ?array $data = [];

    /** @var array<int, array<int, list<string>>> */
    private array $findingsByTerm = [];

    public static function canAccess(): bool
    {
        return collect(ApplicationFixScreen::cases())->contains(fn (ApplicationFixScreen $screen): bool => static::canAccessScreen($screen));
    }

    public static function canAccessScreen(ApplicationFixScreen $screen): bool
    {
        return PageAccess::allowsPage($screen->permissionKey()) && (bool) auth()->user()?->can('registrar.view');
    }

    public function mount(): void
    {
        $selection = request()->query('screen');
        $screen = is_string($selection) ? ApplicationFixScreen::tryFrom($selection) : null;
        abort_if($screen === null, 404);
        $this->screen = $screen;
        $this->hydrate();
        $this->form->fill();
    }

    public function hydrate(): void
    {
        abort_unless(static::canAccessScreen($this->screen), 403);
    }

    public function getTitle(): string
    {
        return $this->screen->label();
    }

    public function getSubheading(): string
    {
        return match ($this->screen) {
            ApplicationFixScreen::MissingRoom => 'Classes with unassigned, missing or archived rooms.',
            ApplicationFixScreen::ClassProgram => 'Invalid or duplicate class schedules and section or instructor time conflicts.',
            ApplicationFixScreen::RoomAssignment => 'Unavailable room assignments and room time conflicts.',
        };
    }

    protected function getHeaderActions(): array
    {
        if ($this->screen === ApplicationFixScreen::ClassProgram) {
            return ClassPrograms::canAccess() ? [Action::make('classPrograms')->label('Open class programs')->url(ClassPrograms::getUrl())] : [];
        }

        return RoomAssignments::canAccess() ? [Action::make('roomAssignments')->label('Open room assignments')->url(RoomAssignments::getUrl())] : [];
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->columns(['default' => 1, 'md' => 2])->components(
            YearSemesterPicker::tap(YearSemesterPicker::make('term_id', YearSemesterPicker::terms()),
                fn (Select $semester): Select => $semester->live()->afterStateUpdated(fn () => $this->resetTable())),
        );
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedSchema::make('form'), EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => ClassSchedule::query()->with(['subject', 'section', 'room'])->whereKey(array_keys($this->findings())))
            ->defaultSort('id')
            ->columns([
                TextColumn::make('subject.code')->label('Subject')->searchable()
                    ->description(fn (ClassSchedule $record): ?string => $record->subject?->name)->placeholder('—'),
                TextColumn::make('section.name')->label('Section')->searchable()->placeholder('—'),
                TextColumn::make('room.code')->label('Room')->searchable()->placeholder('—'),
                TextColumn::make('meeting')->label('Meeting')
                    ->state(fn (ClassSchedule $record): string => trim(ClassSchedule::formatDays((array) $record->days)
                        ." {$record->time_from} – {$record->time_to}")),
                TextColumn::make('findings')->label('Findings')->state(fn (ClassSchedule $record): array => $this->findings()[$record->id] ?? [])
                    ->listWithLineBreaks()->wrap(),
            ])
            ->emptyStateHeading(fn (): string => filled($this->data['term_id'] ?? null) ? 'No matching findings' : 'Choose a school year and semester');
    }

    /** @return array<int, list<string>> */
    private function findings(): array
    {
        $termId = filter_var($this->data['term_id'] ?? null, FILTER_VALIDATE_INT);
        if (! $termId) {
            return [];
        }

        if (! array_key_exists($termId, $this->findingsByTerm)) {
            $term = Term::query()->find($termId);
            $checks = app(ClassScheduleChecks::class);
            $this->findingsByTerm[$termId] = $term === null ? [] : match ($this->screen) {
                ApplicationFixScreen::MissingRoom => $checks->missingRooms($term),
                ApplicationFixScreen::ClassProgram => $checks->classProgram($term),
                ApplicationFixScreen::RoomAssignment => $checks->roomAssignments($term),
            };
        }

        return $this->findingsByTerm[$termId];
    }
}
