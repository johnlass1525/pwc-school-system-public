<?php

namespace App\Modules\Registrar\Filament\Resources\Enrollments\RelationManagers;

use App\Modules\Registrar\Enums\SubjectRemark;
use App\Modules\Registrar\Enums\SubjectTerm;
use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Registrar\Services\PrerequisiteService;
use App\Modules\Registrar\Services\GradingService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns\IconColumn;
use Illuminate\Validation\ValidationException;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** The student's subject load for this enrollment, with period grades and final grade. */
class SubjectsRelationManager extends RelationManager
{
    protected static string $relationship = 'subjects';

    protected static ?string $title = 'Subjects & grades';

    public function isReadOnly(): bool
    {
        return false;
    }

    private function enrollment(): Enrollment
    {
        return $this->getOwnerRecord();
    }

    /** @return array<int, string> option subject id => "GEEL 001 - Gender and Society" for an elective slot */
    private function electiveOptions(EnrollmentSubject $record): array
    {
        $line = $this->enrollment()->curriculum?->subjects()->with('options')->where('subject_id', $record->subject_id)->first();

        return $line?->options->mapWithKeys(fn (Subject $s) => [$s->id => "{$s->code} - {$s->name}"])->all() ?? [];
    }

    /** @return \Illuminate\Support\Collection<int, \Illuminate\Support\Collection<int, ClassSchedule>> subject id => schedules */
    private function schedules(): \Illuminate\Support\Collection
    {
        return $this->scheduleCache ??= ClassSchedule::query()
            ->with('room')
            ->where('term_id', $this->enrollment()->term_id)
            ->where('section_id', $this->enrollment()->section_id)
            ->orderBy('component')->orderBy('time_from')
            ->get()
            ->groupBy('subject_id');
    }

    private ?\Illuminate\Support\Collection $scheduleCache = null;

    /** Unmet prerequisite codes of a subject for this student, or '' if none. */
    private function unmetFor(mixed $subjectId): string
    {
        $subject = $subjectId ? Subject::find($subjectId) : null;
        if (! $subject) {
            return '';
        }

        return PrerequisiteService::codes(app(PrerequisiteService::class)
            ->unmetForSubject($this->enrollment()->student, $this->enrollment()->curriculum, $subject));
    }

    public function table(Table $table): Table
    {
        $department = $this->enrollment()->gradeLevel->department;
        $grading = app(GradingService::class);
        $decimals = $department->usesPointScale() ? 2 : 0;

        $periodColumns = collect($grading->periods($department))
            ->map(fn (string $label, string $period) => TextColumn::make("period_{$period}")
                ->label($label)
                ->alignCenter()
                ->state(fn (EnrollmentSubject $record) => $record->gradeFor($period)?->grade)
                ->numeric($decimals)
                ->placeholder('-'))
            ->values()
            ->all();

        $usesTerms = SubjectTerm::appliesTo($department, $this->enrollment()->term->type);

        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['subject', 'grades'])->orderByRaw('coalesce(term, 0)')->orderBy('id'))
            ->paginated(false)
            ->columns([
                TextColumn::make('subject.code')->label('Code'),
                TextColumn::make('subject.name')->label('Subject')->wrap(),
                TextColumn::make('term')->label('Term')->badge()->color('warning')->placeholder('Whole sem')
                    ->visible($usesTerms),
                // Days / time / room of this subject in the student's section (from Class programs).
                TextColumn::make('schedule')
                    ->label('Schedule')
                    ->state(fn (EnrollmentSubject $record) => ($record->section_id
                            ? app(\App\Modules\Registrar\Services\ChangeOfSubjectsService::class)->schedules($this->enrollment(), $record->subject_id, $record->section_id)->load('room')
                            : $this->schedules()->get($record->subject_id))
                        ?->map(fn (ClassSchedule $s) => ($record->section_id ? $record->section?->name.' · ' : '').trim("{$s->component->getLabel()} {$s->schedule_text}".($s->room ? " · {$s->room->code}" : '')))
                        ->all())
                    ->listWithLineBreaks()
                    ->placeholder('-')
                    ->visible(fn () => $this->enrollment()->section_id !== null || $this->enrollment()->subjects()->whereNotNull('section_id')->exists()),
                TextColumn::make('subject.units')->label('Units')->visible($department->usesPointScale()),
                ...$periodColumns,
                TextColumn::make('final_grade')->label('Final grade')->alignCenter()->numeric($decimals)->weight('bold')->placeholder('-'),
                TextColumn::make('remark')->badge()->placeholder('-'),
                IconColumn::make('prerequisite_override')
                    ->label('Override')
                    ->icon(fn ($state) => $state ? Heroicon::OutlinedExclamationTriangle : null)
                    ->color('warning')
                    ->tooltip(fn (EnrollmentSubject $record) => $record->prerequisite_override ? "Prerequisite overridden: {$record->prerequisite_override}" : null)
                    ->visible(fn () => $this->enrollment()->subjects()->whereNotNull('prerequisite_override')->exists()),
            ])
            ->headerActions([
                Action::make('addSubject')
                    ->label('Add subject')
                    ->icon(Heroicon::OutlinedPlus)
                    ->visible(fn () => auth()->user()->can('update', $this->enrollment()))
                    ->schema([
                        Select::make('subject_id')
                            ->label('Subject')
                            ->searchable()
                            ->required()
                            ->live()
                            ->options(fn () => Subject::query()
                                ->where('department', $department)
                                ->where('is_active', true)
                                ->whereNotIn('id', $this->enrollment()->subjects()->pluck('subject_id'))
                                ->orderBy('code')
                                ->get()
                                ->mapWithKeys(fn (Subject $s) => [$s->id => "{$s->code} - {$s->name}"])),
                        TextInput::make('prerequisite_override')
                            ->label('Reason for overriding prerequisites')
                            ->placeholder('e.g. credited from previous school, petitioned subject')
                            ->maxLength(255)
                            ->visible(fn (Get $get) => $this->unmetFor($get('subject_id')) !== '')
                            ->required(fn (Get $get) => $this->unmetFor($get('subject_id')) !== '')
                            ->helperText(fn (Get $get) => ($u = $this->unmetFor($get('subject_id'))) ? "Not yet passed: {$u}. The reason is saved to the audit log." : null),
                        ToggleButtons::make('term')
                            ->label('Term')
                            ->options(SubjectTerm::class)
                            ->inline()
                            ->visible($usesTerms)
                            ->helperText('Leave unselected to use the term set in the curriculum (or whole semester).'),
                    ])
                    ->action(function (array $data, Action $action) {
                        try {
                            app(EnrollmentService::class)->addSubject(
                                $this->enrollment(),
                                Subject::query()->findOrFail($data['subject_id']),
                                $data['prerequisite_override'] ?? null,
                                $data['term'] ?? null,
                            );
                        } catch (ValidationException $e) {
                            Notification::make()->danger()->title('Subject not added')->body(collect($e->errors())->flatten()->first())->send();
                            $action->halt();
                        }
                    }),
            ])
            ->recordActions([
                Action::make('setTerm')
                    ->label('Set term')
                    ->color('gray')
                    ->visible(fn () => $usesTerms && auth()->user()->can('update', $this->enrollment()))
                    ->fillForm(fn (EnrollmentSubject $record) => ['term' => $record->term?->value])
                    ->schema([
                        ToggleButtons::make('term')->label('Term')->options(SubjectTerm::class)->inline()
                            ->helperText('Leave unselected if the subject runs the whole semester.'),
                    ])
                    ->action(fn (EnrollmentSubject $record, array $data) => app(EnrollmentService::class)->setTerm(
                        $record,
                        ($data['term'] ?? null) instanceof SubjectTerm ? $data['term'] : SubjectTerm::tryFrom((int) ($data['term'] ?? 0)),
                    )),
                // Elective slot (e.g. "GE Elective 1"): replace it with the option the student chose.
                Action::make('chooseElective')
                    ->label('Choose elective')
                    ->color('info')
                    ->visible(fn (EnrollmentSubject $record) => auth()->user()->can('update', $this->enrollment())
                        && $record->grades->isEmpty()
                        && $this->electiveOptions($record) !== [])
                    ->schema(fn (EnrollmentSubject $record) => [
                        Select::make('subject_id')->label("Take instead of {$record->subject->code}")
                            ->options($this->electiveOptions($record))->required(),
                    ])
                    ->action(function (EnrollmentSubject $record, array $data, Action $action) {
                        try {
                            app(EnrollmentService::class)->chooseElective($record, Subject::query()->findOrFail($data['subject_id']));
                        } catch (ValidationException $e) {
                            Notification::make()->danger()->title('Not changed')->body(collect($e->errors())->flatten()->first())->send();
                            $action->halt();
                        }
                    }),
                Action::make('markIncomplete')
                    ->label('Mark INC')
                    ->color('warning')
                    ->visible(fn (EnrollmentSubject $record) => auth()->user()->can('registrar.grades')
                        && ! in_array($record->remark, [...SubjectRemark::dropped(), SubjectRemark::Incomplete], true))
                    ->requiresConfirmation()
                    ->action(fn (EnrollmentSubject $record) => $grading->markIncomplete($record)),
                Action::make('drop')
                    ->label('Drop')
                    ->color('danger')
                    ->visible(fn (EnrollmentSubject $record) => auth()->user()->can('update', $this->enrollment())
                        && ! $record->remark?->isDropped())
                    ->requiresConfirmation()
                    ->modalDescription('The subject stays on the record marked DRP.')
                    ->action(fn (EnrollmentSubject $record) => app(EnrollmentService::class)
                        ->dropSubject($this->enrollment(), $record->subject)),
            ]);
    }
}
