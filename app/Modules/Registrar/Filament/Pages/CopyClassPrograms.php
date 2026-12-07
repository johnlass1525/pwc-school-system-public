<?php

namespace App\Modules\Registrar\Filament\Pages;

use App\Modules\Accounts\Support\PageAccess;
use App\Support\Filament\InSidebarSection;
use App\Modules\Registrar\Filament\Resources\Curricula\CurriculumResource;
use App\Modules\Registrar\Models\SchoolYear;
use App\Modules\Registrar\Models\Term;
use App\Modules\Registrar\Services\ClassProgramCopyService;
use App\Support\Forms\YearSemesterPicker;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * Registrar > Copy class programs: reuse a school year and semester's sections and class schedules in another
 * school year (same semester), e.g. at the start of a new school year. See ClassProgramCopyService.
 */
class CopyClassPrograms extends Page
{
    use InSidebarSection;

    protected static string|UnitEnum|null $navigationGroup = 'Enrollment';

    /** In the Class Programs dropdown of the Enrollment menu. */
    protected static ?string $navigationParentItem = 'Class Programs';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Use Previous Class Program';

    protected static ?string $title = 'Use previous class program';

    protected static ?string $slug = 'copy-class-programs';

    /** @var array<string, mixed> */
    public ?array $data = [];

    /** @var array{sections_created: int, sections_reused: int, copied: int, skipped: array<int, string>}|null */
    public ?array $report = null;

    /** Same access as editing Class programs. */
    public static function canAccess(): bool
    {
        return PageAccess::allows(ClassPrograms::class) && (bool) auth()->user()?->can('registrar.setup');
    }

    public function mount(): void
    {
        $this->form->fill(['program_id' => null, 'with_instructors' => true]);
        $this->data['to_term_id'] = $this->nextYearTerm()?->id;
        $this->data[YearSemesterPicker::yearField('to_term_id')] = $this->nextYearTerm()?->schoolYear->name;
    }

    private function term(string $field): ?Term
    {
        return ($id = $this->data[$field] ?? null) ? Term::query()->find($id) : null;
    }

    /** The same semester in the school year after the "copy from" one. */
    private function nextYearTerm(): ?Term
    {
        $from = $this->term('from_term_id');
        $next = $from ? SchoolYear::query()->where('starts_on', '>', $from->schoolYear->starts_on)->orderBy('starts_on')->first() : null;

        return $next?->terms()->where('type', $from->type)->first();
    }

    private function preview(mixed $fromId, mixed $toId, mixed $programId): string
    {
        $from = $fromId ? Term::find($fromId) : null;
        $to = $toId ? Term::find($toId) : null;
        if (! $from) {
            return '';
        }

        $source = app(ClassProgramCopyService::class)->sourceSchedules($from, $programId ? (int) $programId : null);
        $text = sprintf('%d class schedule(s) in %d section(s) of %s', $source->count(), $source->pluck('section_id')->unique()->count(), $from->name);

        return $to ? "{$text} will be copied to {$to->name}." : "{$text}. Choose where to copy them.";
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make('Copy from')
                ->schema([Grid::make(['default' => 1, 'md' => 2])->schema(
                    YearSemesterPicker::tap(YearSemesterPicker::make('from_term_id', YearSemesterPicker::terms()),
                        fn (Select $term) => $term->required()->live()->afterStateUpdated(function () {
                            $next = $this->nextYearTerm();
                            $this->data['to_term_id'] = $next?->id;
                            $this->data[YearSemesterPicker::yearField('to_term_id')] = $next?->schoolYear->name;
                            $this->report = null;
                        })),
                )]),
            Section::make('Copy to')
                ->description('The same semester of another school year. Sections with the same name, year level and course are reused there; the others are created.')
                ->schema([Grid::make(['default' => 1, 'md' => 2])->schema(
                    YearSemesterPicker::tap(YearSemesterPicker::make('to_term_id', YearSemesterPicker::terms(), startOnCurrent: false),
                        fn (Select $term) => $term->required()->live()->afterStateUpdated(fn () => $this->report = null)),
                )]),
            Section::make('Options')
                ->columns(['default' => 1, 'md' => 2])
                ->schema([
                    Select::make('program_id')
                        ->label('Course')
                        ->placeholder('All courses and levels')
                        ->options(fn () => CurriculumResource::programOptions())
                        ->searchable()
                        ->live(),
                    Toggle::make('with_instructors')
                        ->label('Keep the instructors')
                        ->helperText('Off: the copied classes have no instructor yet.')
                        ->inline(false),
                    Text::make(fn (Get $get) => $this->preview($get('from_term_id'), $get('to_term_id'), $get('program_id')))->weight('bold')->columnSpanFull(),
                ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('copy')
                ->footer([
                    Actions::make([
                        Action::make('copy')->label('Copy class programs')->icon(Heroicon::OutlinedDocumentDuplicate)
                            ->requiresConfirmation()
                            ->modalDescription(fn () => $this->preview($this->data['from_term_id'] ?? null, $this->data['to_term_id'] ?? null, $this->data['program_id'] ?? null))
                            ->action(fn () => $this->copy()),
                        Action::make('open')->label('Open Class programs')->link()->icon(Heroicon::OutlinedCalendarDays)
                            ->url(fn () => ClassPrograms::getUrl()),
                    ]),
                ]),
            Text::make(fn () => $this->reportText())->visible(fn () => $this->report !== null),
        ]);
    }

    private function reportText(): string
    {
        if ($this->report === null) {
            return '';
        }
        $r = $this->report;
        $text = sprintf('Copied %d schedule(s). Sections: %d created, %d reused.', $r['copied'], $r['sections_created'], $r['sections_reused']);

        return $r['skipped'] === [] ? $text : $text.' Skipped '.count($r['skipped']).': '.implode(' | ', $r['skipped']);
    }

    public function copy(): void
    {
        abort_unless(self::canAccess(), 403);
        $data = $this->form->getState();

        try {
            $this->report = app(ClassProgramCopyService::class)->copy(
                Term::query()->findOrFail($data['from_term_id']),
                Term::query()->findOrFail($data['to_term_id']),
                filled($data['program_id'] ?? null) ? (int) $data['program_id'] : null,
                (bool) ($data['with_instructors'] ?? true),
            );
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(collect($e->errors())->mapWithKeys(fn ($m, $field) => ["data.{$field}" => $m])->all());
        }

        $notification = Notification::make()->title($this->reportText())->persistent();
        ($this->report['skipped'] === [] ? $notification->success() : $notification->warning())->send();
    }
}
