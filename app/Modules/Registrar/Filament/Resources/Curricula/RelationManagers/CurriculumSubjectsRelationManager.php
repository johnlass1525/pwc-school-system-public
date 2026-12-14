<?php

namespace App\Modules\Registrar\Filament\Resources\Curricula\RelationManagers;

use App\Modules\Accounts\Services\SystemParameters;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\SubjectTerm;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Filament\Resources\Curricula\Pages\EditCurriculum;
use App\Modules\Registrar\Filament\Resources\Subjects\SubjectResource;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\CurriculumSubject;
use App\Modules\Registrar\Models\GradeLevel;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Services\ProspectusService;
use Closure;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\TextInputColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rules\Unique;

/**
 * Curriculum builder: pick Year and Term, then add the subjects with their order number,
 * hours/units (from the subject) and prerequisites. Shown on the curriculum's Build page.
 */
class CurriculumSubjectsRelationManager extends RelationManager
{
    protected static string $relationship = 'subjects';

    protected static ?string $title = 'Subjects';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $pageClass === EditCurriculum::class;
    }

    public function isReadOnly(): bool
    {
        return app(SystemParameters::class)->curriculumLocked($this->curriculum()->getKey());
    }

    private function curriculum(): Curriculum
    {
        return $this->getOwnerRecord();
    }

    /** @return array<int|string, string> year level id => "First Year" */
    private function yearOptions(): array
    {
        return GradeLevel::query()
            ->where('department', $this->curriculum()->department)
            ->orderBy('sort_order')
            ->get()
            ->mapWithKeys(fn (GradeLevel $l) => [$l->id => ProspectusService::yearLabel($l)])
            ->all();
    }

    /** @return array<string, string> */
    private function termOptions(): array
    {
        $department = $this->curriculum()->department;

        return collect($department->curriculumTermTypes())
            ->mapWithKeys(fn (TermType $t) => [$t->value => ProspectusService::termLabel($t)])
            ->all();
    }

    /** College curricula split semesters into 1st and 2nd Term. */
    private function usesTerms(): bool
    {
        return $this->curriculum()->department === Department::College;
    }

    private function filterValue(string $filter): ?string
    {
        return $this->getTableFilterState($filter)['value'] ?? null;
    }

    public function form(Schema $schema): Schema
    {
        $department = $this->curriculum()->department;

        return $schema->columns(2)->components([
            Select::make('grade_level_id')
                ->label('Year')
                ->options(fn () => $this->yearOptions())
                ->default(fn () => $this->filterValue('grade_level_id') ?? array_key_first($this->yearOptions()))
                ->required()
                ->live(),
            Select::make('term_type')
                ->label('Semester')
                ->options(fn () => $this->termOptions())
                ->default(fn () => $this->filterValue('term_type') ?? TermType::FirstSemester->value)
                ->required()
                ->live(),
            // College: the half of the semester the subject runs in.
            ToggleButtons::make('term')
                ->label('Term')
                ->options(SubjectTerm::class)
                ->inline()
                ->default(fn () => $this->filterValue('term'))
                ->visible(fn (Get $get) => SubjectTerm::appliesTo($department, $get('term_type')?->value ?? $get('term_type')))
                ->dehydrateStateUsing(fn ($state, Get $get) => SubjectTerm::appliesTo($department, $get('term_type')?->value ?? $get('term_type')) ? $state : null)
                ->helperText('Leave unselected if the subject runs the whole semester.'),
            Select::make('subject_id')
                ->label('Subject')
                ->options(fn () => Subject::query()->where('department', $department)->where('is_active', true)->orderBy('code')->get()
                    ->mapWithKeys(fn (Subject $s) => [$s->id => "{$s->code} - {$s->name} (".number_format((float) $s->lec_units, 1).'/'.number_format((float) $s->lab_units, 1).')']))
                ->searchable()
                ->required()
                ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->where('curriculum_id', $this->curriculum()->id))
                ->validationMessages(['unique' => 'This subject is already in the curriculum.'])
                ->createOptionForm(SubjectResource::subjectFields($department))
                ->createOptionModalHeading('New subject')
                ->createOptionUsing(fn (array $data) => Subject::query()->create([...$data, 'department' => $department, 'is_active' => true])->getKey())
                ->helperText('Not in the list? Use + to create the subject here.')
                ->columnSpanFull(),
            TextInput::make('sort_order')
                ->label('Subject order number')
                ->numeric()->minValue(0)
                ->default(fn (Get $get) => $this->nextOrderNumber($get)),
            Select::make('prerequisites')
                ->label('Pre-requisite')
                ->multiple()
                ->relationship(
                    'prerequisites',
                    'code',
                    modifyQueryUsing: fn (Builder $query, Get $get) => $query->whereIn('subjects.id', $this->earlierSubjectIds($get)),
                )
                ->getOptionLabelFromRecordUsing(fn (Subject $record) => "{$record->code} - {$record->name}")
                ->preload()
                ->rule(fn (Get $get) => function (string $attribute, mixed $value, Closure $fail) use ($get) {
                    $invalid = array_diff((array) $value, $this->earlierSubjectIds($get));
                    if ($invalid !== []) {
                        $codes = Subject::query()->whereIn('id', $invalid)->pluck('code')->implode(', ');
                        $fail("{$codes} is not in an earlier term of this curriculum, so it can't be a prerequisite.");
                    }
                })
                ->helperText('Only subjects from earlier terms are listed.'),
            Select::make('corequisites')
                ->label('Co-requisite')
                ->multiple()
                ->relationship(
                    'corequisites',
                    'code',
                    modifyQueryUsing: fn (Builder $query, Get $get) => $query
                        ->whereIn('subjects.id', $this->curriculum()->subjects()->pluck('subject_id'))
                        ->whereKeyNot($get('subject_id') ?? 0),
                )
                ->getOptionLabelFromRecordUsing(fn (Subject $record) => "{$record->code} - {$record->name}")
                ->preload()
                ->helperText('Taken in the same term (or passed before), e.g. a laboratory with its lecture.'),
            Select::make('standing_grade_level_id')
                ->label('Year standing')
                ->placeholder('None')
                ->options(fn () => GradeLevel::query()->where('department', $this->curriculum()->department)->orderBy('sort_order')
                    ->pluck('name', 'id'))
                ->helperText('Only for students at this year level or higher, e.g. 3rd Year standing for a practicum.'),
            Select::make('options')
                ->label('Elective options')
                ->multiple()
                ->relationship(
                    'options',
                    'code',
                    modifyQueryUsing: fn (Builder $query, Get $get) => $query->where('department', $department)->whereKeyNot($get('subject_id') ?? 0),
                )
                ->getOptionLabelFromRecordUsing(fn (Subject $record) => "{$record->code} - {$record->name}")
                ->searchable()
                ->preload()
                ->createOptionForm(SubjectResource::subjectFields($department))
                ->createOptionUsing(fn (array $data) => Subject::query()->create([...$data, 'department' => $department, 'is_active' => true])->getKey())
                ->helperText('For an elective slot (e.g. GE Elective 1): the subjects a student may take in its place. Leave empty for regular subjects.')
                ->columnSpanFull(),
        ]);
    }

    private function nextOrderNumber(Get $get): int
    {
        return (int) $this->curriculum()->subjects()
            ->where('grade_level_id', $get('grade_level_id') ?? $this->filterValue('grade_level_id'))
            ->where('term_type', $get('term_type')?->value ?? $get('term_type') ?? $this->filterValue('term_type'))
            ->max('sort_order') + 1;
    }

    /** Subject ids placed in terms before the year / term chosen in the form. */
    private function earlierSubjectIds(Get $get): array
    {
        $level = $get('grade_level_id') ? GradeLevel::find($get('grade_level_id')) : null;
        $term = TermType::tryFrom((string) ($get('term_type')?->value ?? $get('term_type')));
        if (! $level || ! $term) {
            return [];
        }

        $rank = (new CurriculumSubject(['term_type' => $term]))->setRelation('gradeLevel', $level)->termRank();

        return $this->curriculum()->subjects()->with('gradeLevel')->get()
            ->filter(fn (CurriculumSubject $row) => $row->termRank() < $rank)
            ->pluck('subject_id')
            ->all();
    }

    public function table(Table $table): Table
    {
        $c = $this->curriculum();
        $hours = fn (CurriculumSubject $r) => number_format((float) $r->subject->lec_hours, 1).'/'.number_format((float) $r->subject->lab_hours, 1);
        $units = fn (CurriculumSubject $r) => number_format((float) $r->subject->lec_units, 1).'/'.number_format((float) $r->subject->lab_units, 1);

        return $table
            ->heading(fn () => 'CURRICULUM CREATED FOR CY ('.($c->curriculum_year ?? '-').
                (($y = $this->filterValue('grade_level_id')) ? ', '.mb_strtoupper($this->yearOptions()[$y] ?? '') : '').
                (($t = $this->filterValue('term_type')) ? ', '.mb_strtoupper($this->termOptions()[$t] ?? '') : '').')')
            ->modifyQueryUsing(fn ($query) => $query->with(['subject', 'gradeLevel', 'prerequisites', 'corequisites', 'standingLevel', 'options'])
                ->join('grade_levels', 'grade_levels.id', '=', 'curriculum_subjects.grade_level_id')
                ->select('curriculum_subjects.*')
                ->orderBy('grade_levels.sort_order')
                ->orderByRaw("case curriculum_subjects.term_type when 'first_semester' then 1 when 'second_semester' then 2 when 'summer' then 3 else 0 end")
                ->orderBy('curriculum_subjects.sort_order')
                ->orderBy('curriculum_subjects.id'))
            ->defaultGroup(
                Group::make('term_group')
                    ->label('')
                    ->getKeyFromRecordUsing(fn (CurriculumSubject $record) => (string) $record->termRank())
                    ->getTitleFromRecordUsing(fn (CurriculumSubject $record) => ProspectusService::yearLabel($record->gradeLevel).' · '.ProspectusService::termLabel($record->term_type))
                    ->orderQueryUsing(fn ($query) => $query)
                    ->scopeQueryByKeyUsing(fn ($query) => $query)
            )
            ->groupingSettingsHidden()
            ->paginated(false)
            ->searchPlaceholder('Filter by subject code')
            ->columns([
                TextInputColumn::make('sort_order')->label('Order #')->type('number')->rules(['integer', 'min:0'])->width('90px')
                    ->disabled(fn (): bool => $this->isReadOnly()),
                TextColumn::make('subject.code')->label('Sub code')->weight('bold')
                    ->searchable(query: fn (Builder $query, string $search) => $query->whereHas('subject', fn ($q) => $q->where('code', 'like', "{$search}%"))),
                TextColumn::make('subject.name')->label('Sub name')->wrap(),
                TextColumn::make('term')->label('Term')->badge()->color('warning')->placeholder('-')
                    ->visible(fn () => $this->usesTerms()),
                TextColumn::make('subject.subject_group')->label('Sub group')->placeholder('-')->wrap(),
                TextColumn::make('lec_lab_hours')->label('Lec/Lab hour')->state($hours),
                TextColumn::make('lec_lab_units')->label('Lec/Lab unit')->state($units),
                TextColumn::make('prerequisites.code')->label('Pre-requisite')->badge()->color('gray')->placeholder('-'),
                TextColumn::make('corequisites.code')->label('Co-requisite')->badge()->color('gray')->placeholder('-')->toggleable(),
                TextColumn::make('standingLevel.name')->label('Standing')->placeholder('-')->toggleable(),
                TextColumn::make('options.code')->label('Elective options')->badge()->color('info')->placeholder('-')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('grade_level_id')->label('Year')->options(fn () => $this->yearOptions())
                    ->default(fn () => array_key_first($this->yearOptions())),
                SelectFilter::make('term_type')->label('Semester')->options(fn () => $this->termOptions())
                    ->default(TermType::FirstSemester->value),
                SelectFilter::make('term')->label('Term')->options(SubjectTerm::class)->placeholder('Both terms')
                    ->visible(fn () => $this->usesTerms()),
            ], layout: FiltersLayout::AboveContent)
            ->filtersFormColumns(3)
            ->deferFilters(false) // switching Year / Semester / Term updates the list right away
            ->headerActions([
                CreateAction::make()->label('Add subject')->createAnother(true),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->emptyStateHeading('No subjects for this year and term yet')
            ->emptyStateDescription('Click Add subject. Change Year and Term above to work on another semester; clear them to see the whole curriculum.');
    }
}
