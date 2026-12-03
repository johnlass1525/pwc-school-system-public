<?php

namespace App\Modules\Registrar\Filament\Pages;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Registrar\Filament\Pages\Concerns\PicksStudentEnrollment;
use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Registrar\Services\ChangeOfSubjectsService;
use App\Support\Filament\InSidebarSection;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * Change of subjects - drop / withdraw: tick subjects of a student's enrollment and drop them
 * (DRP, W, or not recorded on the TOR), or remove subjects enrolled by mistake.
 */
class DropSubjects extends Page implements HasTable
{
    use InSidebarSection;
    use InteractsWithTable;
    use PicksStudentEnrollment;

    protected static string|UnitEnum|null $navigationGroup = 'Enrollment';

    /** In the Change of Subjects dropdown of the Enrollment menu. */
    protected static ?string $navigationParentItem = 'Change of Subjects';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Drop/Withdraw';

    protected static ?string $title = 'Change of subjects: drop / withdraw';

    protected static ?string $slug = 'drop-subjects';

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class) && (bool) auth()->user()?->can('registrar.enroll');
    }

    public function mount(): void
    {
        $this->form->fill([...$this->pickerDefaults(), 'remark' => 'not_recorded', 'error_in_enrollment' => false, 'show_dropped' => false]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->columns(['default' => 1, 'md' => 2])->components([
            ...$this->pickerComponents(),
            Checkbox::make('error_in_enrollment')
                ->label('Drop reason is due to error in enrollment')
                ->helperText('The subject is taken off the record completely (only if it has no grades).')
                ->live(),
            Toggle::make('show_dropped')->label('Show the dropped subjects')->live()->afterStateUpdated(fn () => $this->resetTable()),
            Select::make('remark')
                ->label('Remark in TOR / grade sheet')
                ->options(ChangeOfSubjectsService::DROP_REMARKS)
                ->selectablePlaceholder(false)
                ->hidden(fn () => (bool) ($this->data['error_in_enrollment'] ?? false)),
            DatePicker::make('approved_on')->label('Date approved')->default(today())->maxDate(today()),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Student')
                ->headerActions([
                    Action::make('goToAdd')->label('Go to add')->icon(Heroicon::OutlinedPlusCircle)->link()
                        ->visible(fn () => AddSubjects::canAccess())
                        ->url(fn () => AddSubjects::getUrl(array_filter(['enrollment' => $this->data['enrollment_id'] ?? null]))),
                ])
                ->schema([EmbeddedSchema::make('form')]),
            Section::make('Student information')
                ->visible(fn () => $this->enrollment() !== null)
                ->schema(fn () => $this->studentEntries()),
            Text::make('Choose a student and the school year / term.')->visible(fn () => $this->enrollment() === null),
            EmbeddedTable::make()->visible(fn () => $this->enrollment() !== null),
        ]);
    }

    /** @return array<int, string> "Lec T-TH-SAT 7:05 PM - 9:05 PM" lines for a subject on the load */
    private function scheduleLines(EnrollmentSubject $line): array
    {
        return app(ChangeOfSubjectsService::class)
            ->schedules($line->enrollment, $line->subject_id, $line->effectiveSectionId())
            ->map(fn (ClassSchedule $s) => trim("{$s->schedule_text}".($s->subject_term ? " ({$s->subject_term->getLabel()})" : '')))
            ->all();
    }

    /** @return array<int, string> */
    private function roomLines(EnrollmentSubject $line): array
    {
        return app(ChangeOfSubjectsService::class)
            ->schedules($line->enrollment, $line->subject_id, $line->effectiveSectionId())
            ->map(fn (ClassSchedule $s) => $s->room?->code ?? 'TBA')->unique()->values()->all();
    }

    private function reasonField(): Textarea
    {
        return Textarea::make('reason')->label('Reason for dropping')->required()->minLength(5)->maxLength(255)->rows(3);
    }

    private function runDrop(array $lineIds, string $remark, string $reason, Action|BulkAction $action): void
    {
        try {
            $count = app(ChangeOfSubjectsService::class)->drop(
                $this->enrollment(),
                $lineIds,
                $remark,
                $reason,
                $this->data['approved_on'] ?? null,
                (bool) ($this->data['error_in_enrollment'] ?? false),
            );
        } catch (ValidationException $e) {
            Notification::make()->danger()->title('Not saved')->body(collect($e->errors())->flatten()->first())->send();
            $action->halt();
        }

        $this->forget();
        Notification::make()->success()->title(($this->data['error_in_enrollment'] ?? false)
            ? "{$count} subject(s) removed" : "{$count} subject(s) dropped")->send();
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Subjects enrolled')
            ->description('Tick the subjects to drop, then use "Drop / withdraw selected".')
            ->query(fn () => EnrollmentSubject::query()
                ->with(['subject', 'section', 'enrollment.section', 'grades'])
                ->where('enrollment_id', $this->data['enrollment_id'] ?? 0)
                ->when(! ($this->data['show_dropped'] ?? false), fn ($query) => $query->where(fn ($q) => $q->whereNull('remark')->orWhereNotIn('remark', ['dropped', 'withdrawn']))))
            ->defaultSort('id')
            ->paginated(false)
            ->checkIfRecordIsSelectableUsing(fn (EnrollmentSubject $record) => ! $record->isDropped())
            ->columns([
                TextColumn::make('subject.code')->label('Subject code')->weight('medium'),
                TextColumn::make('subject.name')->label('Subject title')->wrap(),
                TextColumn::make('subject.lec_units')->label('Lec. units')->numeric(1)->alignCenter(),
                TextColumn::make('subject.lab_units')->label('Lab. units')->numeric(1)->alignCenter(),
                TextColumn::make('subject.units')->label('Total units')->numeric(1)->alignCenter()->weight('bold'),
                TextColumn::make('section_name')->label('Section')
                    ->state(fn (EnrollmentSubject $r) => $r->section?->name ?? $r->enrollment->section?->name)->placeholder('-'),
                TextColumn::make('room')->label('Room #')->state(fn (EnrollmentSubject $r) => $this->roomLines($r))->listWithLineBreaks()->placeholder('-'),
                TextColumn::make('schedule')->label('Schedule')->state(fn (EnrollmentSubject $r) => $this->scheduleLines($r))->listWithLineBreaks()->placeholder('Not scheduled'),
                TextColumn::make('remark')->label('Status')->badge()->placeholder('Enrolled')
                    ->description(fn (EnrollmentSubject $r) => $r->isDropped()
                        ? trim(($r->dropped_on?->format('M j, Y') ?? '').($r->hide_on_records ? ' · not on records' : '')) : null),
            ])
            ->toolbarActions([
                BulkAction::make('drop')
                    ->label(fn () => ($this->data['error_in_enrollment'] ?? false) ? 'Remove selected (error in enrollment)' : 'Drop / withdraw selected')
                    ->icon(Heroicon::OutlinedMinusCircle)
                    ->color('danger')
                    ->modalHeading('Drop subjects')
                    ->modalDescription(fn () => ($this->data['error_in_enrollment'] ?? false)
                        ? 'The ticked subjects are taken off the enrollment completely.'
                        : 'Remark in TOR / grade sheet: '.ChangeOfSubjectsService::DROP_REMARKS[$this->data['remark'] ?? 'not_recorded'].'.')
                    ->schema([$this->reasonField()])
                    ->action(fn (EloquentCollection $records, array $data, BulkAction $action) => $this->runDrop($records->modelKeys(), $this->data['remark'] ?? 'not_recorded', $data['reason'], $action))
                    ->deselectRecordsAfterCompletion(),
            ])
            ->recordActions([
                Action::make('wGrade')
                    ->label('W grade')
                    ->tooltip('Change status to dropped with a W (withdrawn) grade')
                    ->color('warning')
                    ->visible(fn (EnrollmentSubject $record) => ! $record->isDropped())
                    ->modalHeading(fn (EnrollmentSubject $record) => "Withdraw {$record->subject->code} (W)")
                    ->schema([$this->reasonField()])
                    ->action(fn (EnrollmentSubject $record, array $data, Action $action) => $this->runDrop([$record->id], 'withdrawn', $data['reason'], $action)),
                Action::make('restore')
                    ->label('Restore')
                    ->color('success')
                    ->visible(fn (EnrollmentSubject $record) => $record->isDropped())
                    ->schema([Textarea::make('reason')->label('Reason')->required()->minLength(5)->maxLength(255)->rows(2)])
                    ->action(function (EnrollmentSubject $record, array $data) {
                        app(ChangeOfSubjectsService::class)->restore($record, $data['reason']);
                        $this->forget();
                        Notification::make()->success()->title("{$record->subject->code} is back on the load")->send();
                    }),
            ])
            ->emptyStateHeading('No subjects on this enrollment');
    }
}
