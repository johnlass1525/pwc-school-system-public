<?php

namespace App\Modules\HR\Filament\Resources\FacultyEvaluations;

use App\Modules\Accounts\Support\ChecksPageAccess;
use App\Modules\HR\Filament\Resources\FacultyEvaluations\Pages\ManageFacultyEvaluations;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\FacultyEvaluation;
use App\Modules\HR\Models\FacultyQuestionnaire;
use App\Modules\HR\Services\FacultyEvaluationService;
use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Models\Term;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class FacultyEvaluationResource extends Resource
{
    use ChecksPageAccess;

    protected static ?string $model = FacultyEvaluation::class;

    protected static ?string $slug = 'faculty-evaluations';

    protected static ?string $navigationLabel = 'Evaluation';

    protected static ?string $modelLabel = 'evaluation';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static string|UnitEnum|null $navigationGroup = 'HR';

    protected static ?int $navigationSort = 40;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Evaluation details')->extraAttributes(['class' => 'pwc-evaluation-section'])
                ->schema([
                    TextInput::make('title')->required()->maxLength(255),
                    Select::make('faculty_questionnaire_id')
                        ->label('Questionnaire')->required()->searchable()->hiddenOn('edit')
                        ->options(fn (): array => FacultyQuestionnaire::query()->locked()->orderBy('title')->pluck('title', 'id')->all())
                        ->default(fn (): ?int => FacultyQuestionnaire::query()->locked()->oldest('id')->value('id'))
                        ->helperText('Lock a questionnaire in Questionnaire Management to make it available here.'),
                ]),
            Section::make('Assigned class')->extraAttributes(['class' => 'pwc-evaluation-section'])
                ->hiddenOn('edit')->columns(['default' => 1, 'md' => 2])
                ->schema([
                    Select::make('term_id')
                        ->label('School year and term')
                        ->options(fn (): array => self::termOptions())
                        ->default(fn (): ?int => Term::current()?->id)
                        ->required()->searchable()->live()
                        ->afterStateUpdated(fn (Set $set) => $set('class_schedule_id', null)),
                    Select::make('class_schedule_id')
                        ->label('Class')
                        ->required()->searchable()->live()
                        ->disabled(fn (Get $get): bool => blank($get('term_id')))
                        ->afterStateUpdated(fn (Set $set) => $set('instructor_id', null))
                        ->options(fn (Get $get): array => self::classOptions($get('term_id'), ''))
                        ->getSearchResultsUsing(fn (string $search, Get $get): array => self::classOptions($get('term_id'), $search))
                        ->getOptionLabelUsing(function (mixed $value, Get $get): ?string {
                            $schedule = app(FacultyEvaluationService::class)->classes()
                                ->with(['section', 'subject', 'instructor'])
                                ->where('term_id', $get('term_id'))
                                ->find($value);

                            return $schedule ? self::classLabel($schedule) : null;
                        })
                        ->helperText('Search by subject, section, or instructor.'),
                    Select::make('instructor_id')
                        ->label('Instructor to evaluate')
                        ->required()->searchable()
                        ->visible(function (Get $get): bool {
                            $classId = $get('class_schedule_id');
                            if (! $classId) {
                                return false;
                            }

                            $service = app(FacultyEvaluationService::class);
                            $schedule = $service->classes()->with('instructor')->find($classId);

                            return $schedule && ! $service->scheduledInstructor($schedule);
                        })
                        ->options(fn (): array => Employee::query()->active()->orderBy('last_name')->orderBy('first_name')->get()
                            ->mapWithKeys(fn (Employee $employee): array => [$employee->id => "{$employee->full_name} ({$employee->employee_no})"])->all())
                        ->helperText('Select the instructor for this evaluation.')
                        ->columnSpanFull(),
                ]),
            Section::make('Evaluation period')->extraAttributes(['class' => 'pwc-evaluation-section'])
                ->columns(['default' => 1, 'md' => 2])
                ->schema([
                    DatePicker::make('opens_on')->required()->default(fn () => today()),
                    DatePicker::make('closes_on')->required()->afterOrEqual('opens_on')
                        ->helperText('Students can submit through the end of this date.'),
                    Toggle::make('is_published')->label('Publish to students')
                        ->helperText('Eligible students see this evaluation during the dates above.')->columnSpanFull(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->heading('Evaluations')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['term', 'section', 'subject', 'instructor', 'facultyQuestionnaire'])->withCount('responses'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('title')->searchable()->wrap()
                    ->description(fn (FacultyEvaluation $record): string => $record->questionnaire()['title']),
                TextColumn::make('subject.code')->label('Class')
                    ->description(fn (FacultyEvaluation $record): string => $record->section->name)
                    ->searchable(),
                TextColumn::make('instructor.last_name')->label('Instructor')
                    ->formatStateUsing(fn (FacultyEvaluation $record): string => $record->instructor->full_name)
                    ->searchable(['first_name', 'last_name']),
                TextColumn::make('term.name')->label('School term')
                    ->description(fn (FacultyEvaluation $record): ?string => $record->subject_term?->getLabel()),
                TextColumn::make('opens_on')->date()->sortable(),
                TextColumn::make('closes_on')->date()->sortable(),
                TextColumn::make('availability')->label('Status')->badge()
                    ->state(fn (FacultyEvaluation $record): string => $record->availability())
                    ->color(fn (string $state): string => match ($state) {
                        'Open' => 'success',
                        'Scheduled' => 'info',
                        default => 'gray',
                    }),
                TextColumn::make('responses_count')->label('Submissions')->sortable(),
            ])
            ->filters([
                SelectFilter::make('term_id')->label('School year and term')->options(fn (): array => self::termOptions()),
                TrashedFilter::make()->label('Archived evaluations'),
            ])
            ->recordActions([
                Action::make('results')
                    ->label('Scores')
                    ->icon(Heroicon::OutlinedChartBar)
                    ->authorize('view')
                    ->url(fn (FacultyEvaluation $record): string => route('faculty-evaluation.results', $record))
                    ->openUrlInNewTab(),
                EditAction::make()->hidden(fn (FacultyEvaluation $record): bool => $record->trashed()),
                DeleteAction::make()->label('Archive')->modalHeading('Archive evaluation')
                    ->modalDescription('The evaluation will be removed from the active list. Submitted responses will be retained.')
                    ->modalSubmitActionLabel('Archive'),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageFacultyEvaluations::route('/')];
    }

    /** @return array<int, string> */
    private static function termOptions(): array
    {
        return Term::query()->orderByDesc('school_year_id')->orderBy('type')->get()->pluck('name', 'id')->all();
    }

    /** @return array<int, string> */
    private static function classOptions(int|string|null $termId, string $search): array
    {
        $pattern = '%'.trim($search).'%';

        return app(FacultyEvaluationService::class)->classes()
            ->with(['section', 'subject', 'instructor'])
            ->where('term_id', $termId)
            ->where(fn (Builder $query) => $query
                ->whereHas('subject', fn (Builder $subject) => $subject->whereLike('code', $pattern)->orWhereLike('name', $pattern))
                ->orWhereHas('section', fn (Builder $section) => $section->whereLike('name', $pattern))
                ->orWhereHas('instructor', fn (Builder $instructor) => $instructor->whereLike('first_name', $pattern)->orWhereLike('last_name', $pattern)))
            ->orderBy('section_id')->orderBy('subject_id')->limit(50)->get()
            ->mapWithKeys(fn (ClassSchedule $schedule): array => [$schedule->id => self::classLabel($schedule)])
            ->all();
    }

    private static function classLabel(ClassSchedule $schedule): string
    {
        $instructor = app(FacultyEvaluationService::class)->scheduledInstructor($schedule)?->full_name ?? 'Instructor unassigned';

        return "{$schedule->subject->code} · {$schedule->section->name} · {$instructor}";
    }
}
