<?php

namespace App\Modules\Accounting\Filament\Resources\Fees;

use App\Modules\Accounting\Enums\FeeBasis;
use App\Modules\Accounting\Enums\FeeCategory;
use App\Modules\Accounting\Enums\FeeChargeTo;
use App\Modules\Accounting\Filament\Resources\Fees\Pages\ManageBasicEducationFees;
use App\Modules\Accounting\Filament\Resources\Fees\Pages\ManageCollegeFees;
use App\Modules\Accounting\Filament\Resources\Fees\Pages\ManageFees;
use App\Modules\Accounting\Filament\Resources\Fees\Pages\TuitionList;
use App\Modules\Accounting\Models\Fee;
use App\Modules\Accounting\Services\TuitionListService;
use App\Modules\Accounts\Support\ChecksPageAccess;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\GradeLevel;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\SchoolYear;
use App\Modules\Registrar\Models\Subject;
use App\Support\Filament\InSidebarSection;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ReplicateAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Navigation\NavigationItem;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

use function Filament\Support\original_request;

/**
 * Fee maintenance, set up per course / strand: pick the school year and course, then keep its own list of
 * tuition, miscellaneous fees and other charges (subject / hands-on fees are other charges linked to a subject).
 * "All courses (default list)" holds the fees of courses that have no list of their own in a category.
 * College and BED / SHS (Preschool to Senior High) fees are kept on two pages, under Fee maintenance > Fees.
 */
class FeeResource extends Resource
{
    use ChecksPageAccess;
    use InSidebarSection {
        getNavigationItems as sectionNavigationItems;
    }

    /** Fees page of College fees. */
    public const COLLEGE = 'college';

    /** Fees page of Basic Education and Senior High fees (Preschool to Grade 12). */
    public const BASIC_EDUCATION = 'basic-education';

    /** Course filter value for fees without a course (the default list). */
    public const DEFAULT_LIST = 'default';

    /** Year level / semester filter value for fees set to all. */
    public const ALL = 'all';

    protected static ?string $model = Fee::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static string|UnitEnum|null $navigationGroup = 'Fees & Assessment';

    /** In the Fee maintenance dropdown of the Fees & Assessment menu (SidebarSection). */
    protected static ?string $navigationParentItem = 'Fee maintenance';

    protected static ?int $navigationSort = 10;

    protected static ?string $navigationLabel = 'Fees';

    protected static ?string $modelLabel = 'fee';

    protected static ?string $recordTitleAttribute = 'name';

    /** @return array<int, Department> departments whose fees are on the given Fees page (all when none) */
    public static function scopeDepartments(?string $scope): array
    {
        return match ($scope) {
            self::COLLEGE => [Department::College],
            self::BASIC_EDUCATION => array_values(array_filter(Department::cases(), fn (Department $d) => $d !== Department::College)),
            default => Department::cases(),
        };
    }

    /** College or BED / SHS, for the Fees page in use (null elsewhere). */
    public static function scopeOf(mixed $livewire): ?string
    {
        return $livewire instanceof ManageFees ? $livewire->feeScope() : null;
    }

    public static function scopeLabel(?string $scope): string
    {
        return $scope === self::BASIC_EDUCATION ? 'BED / SHS' : 'College';
    }

    /**
     * Fees of the page's departments: set for one of them, or for one of their courses or year levels.
     * Fees for all departments (no department, course or year level, e.g. cashier fees) show on both pages.
     */
    public static function applyScope(Builder $query, ?string $scope): Builder
    {
        if ($scope === null) {
            return $query;
        }
        $departments = array_map(fn (Department $d) => $d->value, self::scopeDepartments($scope));

        return $query->where(fn (Builder $q) => $q
            ->whereIn('fees.department', $departments)
            ->orWhere(fn (Builder $q) => $q->whereNull('fees.department')->where(fn (Builder $q) => $q
                ->whereHas('program', fn (Builder $p) => $p->whereIn('department', $departments))
                ->orWhereHas('gradeLevel', fn (Builder $g) => $g->whereIn('department', $departments))
                ->orWhere(fn (Builder $q) => $q->whereNull('fees.program_id')->whereNull('fees.grade_level_id')))));
    }

    /** Fee maintenance > Fees, opening to its College, BED / SHS and Tuition list pages. */
    public static function getNavigationItems(): array
    {
        $page = fn (string $label, string $name) => NavigationItem::make($label)
            ->url(fn () => static::getUrl($name))
            ->activeWhen(fn (): bool => original_request()->routeIs(static::getRouteBaseName().'.'.$name));

        return array_map(
            fn (NavigationItem $item) => $item->getKey() === static::class
                ? $item->childItems([$page('College', 'index'), $page('BED / SHS', 'basic-education'), $page('Tuition list', 'tuition-list')])
                : $item,
            static::sectionNavigationItems(),
        );
    }

    public static function currentSchoolYearId(): ?int
    {
        return SchoolYear::query()->where('is_current', true)->value('id') ?? SchoolYear::query()->latest('starts_on')->value('id');
    }

    /** @return array<string, string> course filter / copy options: default list first, then "BSIT - Bachelor of ..." */
    public static function courseOptions(?string $scope = null): array
    {
        // "+" keeps the program ids as keys (spreading "..." would renumber them 0, 1, 2...).
        return [self::DEFAULT_LIST => 'All courses (default list)'] + self::programOptions($scope);
    }

    /** @return array<int, string> courses / strands of the page's departments, "BSIT - Bachelor of ..." */
    public static function programOptions(?string $scope = null): array
    {
        return Program::query()->whereIn('department', self::scopeDepartments($scope))
            ->orderBy('department')->orderBy('code')->get()
            ->mapWithKeys(fn (Program $p) => [$p->id => "{$p->code} - {$p->name}"])->all();
    }

    /**
     * Year levels for the Fees page: Senior High split by strand ("Grade 11 - Academics" = "{level id}-{program id}"),
     * the other levels as they are. Pass a program to label only its own levels.
     *
     * @return array<string, string>
     */
    public static function yearLevelOptions(?int $programId = null, ?string $department = null, ?string $scope = null): array
    {
        $inScope = self::scopeDepartments($scope);
        $strands = Program::query()->where('department', Department::SeniorHigh)
            ->where(fn ($q) => $q->where('is_active', true)->when($programId, fn ($q) => $q->orWhere('id', $programId)))
            ->orderBy('code')->get();
        $program = $programId ? Program::query()->find($programId) : null;
        $options = [];

        foreach (GradeLevel::query()->orderBy('sort_order')->get() as $level) {
            $levelDepartment = $level->department->value;
            if (($department && $levelDepartment !== $department) || ($program && $level->department !== $program->department)
                || ! in_array($level->department, $inScope, true)) {
                continue;
            }
            if ($level->department !== Department::SeniorHigh) {
                $options[(string) $level->id] = $level->name;
            } elseif ($program) {
                $options[(string) $level->id] = "{$level->name} - {$program->name}";
            } else {
                foreach ($strands as $strand) {
                    $options["{$level->id}-{$strand->id}"] = "{$level->name} - {$strand->name}";
                }
            }
        }

        return $options;
    }

    /** "{level}-{program}" from yearLevelOptions() => [level id, program id]; a plain level id => [id, null]. */
    public static function splitYearLevel(?string $value): array
    {
        if ($value === null || $value === '' || $value === self::ALL) {
            return [null, null];
        }
        [$level, $program] = array_pad(explode('-', $value, 2), 2, null);

        return [(int) $level, $program !== null ? (int) $program : null];
    }

    /** Course for a new fee: the Year level filter's strand, else the Course filter. */
    public static function defaultProgramId(mixed $livewire): ?int
    {
        [, $strand] = self::splitYearLevel(self::filterValue($livewire, 'grade_level_id'));
        $course = self::filterValue($livewire, 'program_id');

        return $strand ?? ($course && $course !== self::DEFAULT_LIST ? (int) $course : null);
    }

    /** Value of a table filter on the Fees page (for form defaults). */
    public static function filterValue(mixed $livewire, string $filter): ?string
    {
        $value = $livewire?->tableFilters[$filter]['value'] ?? null;

        return $value === null || $value === '' ? null : (string) $value;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Fee')
                ->columns(['default' => 1, 'md' => 3])
                ->schema([
                    Select::make('school_year_id')
                        ->label('School year')
                        ->options(fn () => SchoolYear::query()->orderByDesc('starts_on')->pluck('name', 'id'))
                        ->default(fn ($livewire) => self::filterValue($livewire, 'school_year_id') ?? self::currentSchoolYearId())
                        ->required(),
                    Select::make('category')
                        ->options(FeeCategory::class)
                        ->default(fn ($livewire) => FeeCategory::tryFrom((string) ($livewire->activeTab ?? ''))?->value ?? FeeCategory::Tuition->value)
                        ->required()
                        ->live(),
                    TextInput::make('name')
                        ->label('Fee name')
                        ->required()
                        ->maxLength(255)
                        ->datalist(fn () => Fee::query()->distinct()->orderBy('name')->pluck('name')->all())
                        ->helperText('Type a new name or pick an existing one (same name = same fee in other courses).')
                        ->columnSpan(['md' => 1]),
                    Select::make('basis')
                        ->label('Fee charge type')
                        ->options(FeeBasis::class)
                        ->default(fn ($livewire) => ($livewire->activeTab ?? 'tuition') === 'tuition' ? FeeBasis::PerUnit->value : FeeBasis::Fixed->value)
                        ->required()
                        ->live(),
                    TextInput::make('amount')
                        ->label(fn (Get $get) => self::basis($get) === FeeBasis::PerUnit ? 'Rate per unit' : 'Fee rate')
                        ->numeric()->minValue(0)->maxValue(9999999999.99)->step(0.01)
                        ->prefix('₱')
                        ->required(),
                    TextInput::make('subject_category')
                        ->label('Hands-on subject category')
                        ->helperText('Charged for each subject of this category the student carries (Subjects page → Category).')
                        ->maxLength(100)
                        ->datalist(fn () => Subject::query()->whereNotNull('category')->whereNotIn('category', ['Lecture', 'Lec./Lab.'])
                            ->distinct()->orderBy('category')->pluck('category')->all())
                        ->live(onBlur: true)
                        ->dehydrateStateUsing(fn (?string $state) => filled($state) ? trim(preg_replace('/\s+/', ' ', $state)) : null)
                        ->visible(fn (Get $get) => self::basis($get) === FeeBasis::PerSubject)
                        ->required(fn (Get $get) => self::basis($get) === FeeBasis::PerSubject && blank($get('subject_id'))),
                    Select::make('subject_id')
                        ->label('Or one subject only')
                        ->helperText('Instead of a category: charged only for this subject.')
                        ->live()
                        ->searchable()
                        ->getSearchResultsUsing(fn (string $search) => Subject::query()
                            ->where(fn ($q) => $q->where('code', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%"))
                            ->orderBy('code')->limit(30)->get()->mapWithKeys(fn (Subject $s) => [$s->id => "{$s->code} - {$s->name}"]))
                        ->getOptionLabelUsing(fn ($value) => ($s = Subject::withTrashed()->find($value)) ? "{$s->code} - {$s->name}" : null)
                        ->visible(fn (Get $get) => self::basis($get) === FeeBasis::PerSubject),
                ]),
            Section::make('Course / strand')
                ->description('Each course keeps its own list. A course with fees of its own in a category is charged only those; otherwise it gets the "All courses" fees.')
                ->columns(['default' => 1, 'md' => 4])
                ->schema([
                    Select::make('program_id')
                        ->label('Course / strand')
                        ->placeholder('All courses (default list)')
                        ->options(fn ($livewire) => self::programOptions(self::scopeOf($livewire)))
                        ->default(fn ($livewire) => self::defaultProgramId($livewire))
                        ->searchable()
                        ->live()
                        ->afterStateUpdated(fn (Set $set, $state) => $state ? $set('department', Program::query()->find($state)?->department) : null)
                        ->columnSpan(2),
                    Select::make('department')
                        ->options(fn ($livewire) => collect(self::scopeDepartments(self::scopeOf($livewire)))
                            ->mapWithKeys(fn (Department $d) => [$d->value => $d->getLabel()]))
                        ->placeholder('All departments')
                        ->default(fn ($livewire) => ($p = self::defaultProgramId($livewire))
                            ? Program::query()->find($p)?->department
                            : (self::scopeOf($livewire) === self::COLLEGE ? Department::College : null))
                        // On the College / BED pages a new fee belongs to one department; fees already set for
                        // all departments (e.g. cashier fees) keep that.
                        ->required(fn ($livewire, ?Fee $record) => self::scopeOf($livewire) !== null
                            && ! ($record?->exists && $record->department === null && $record->program_id === null && $record->grade_level_id === null))
                        ->disabled(fn (Get $get) => filled($get('program_id')))
                        ->dehydrated()
                        ->live(),
                    Select::make('grade_level_id')
                        ->label('Year level')
                        ->placeholder('All year')
                        ->helperText('Senior High: the grade and strand, e.g. Grade 11 - Tech Pro.')
                        ->default(fn ($livewire) => self::splitYearLevel(self::filterValue($livewire, 'grade_level_id'))[0])
                        ->options(fn (Get $get, $livewire) => self::yearLevelOptions(
                            filled($get('program_id')) ? (int) $get('program_id') : null,
                            ($d = $get('department')) instanceof Department ? $d->value : $d,
                            self::scopeOf($livewire),
                        ))
                        ->live()
                        // "Grade 11 - Tech Pro" chosen without a course: set the strand and keep the grade level.
                        ->afterStateUpdated(function (Set $set, $state) {
                            [$level, $program] = self::splitYearLevel((string) $state);
                            if ($program) {
                                $set('program_id', $program);
                                $set('department', Department::SeniorHigh);
                                $set('grade_level_id', $level);
                            }
                        }),
                    Select::make('term_type')
                        ->label('Semester')
                        ->options(TermType::class)
                        ->placeholder('All semesters')
                        ->default(fn ($livewire) => ($v = self::filterValue($livewire, 'term_type')) && $v !== self::ALL ? $v : null),
                ]),
            Section::make('Fee parameters')
                ->description('Tick the parameters that apply to this fee.')
                ->columns(['default' => 1, 'md' => 3])
                ->schema([
                    Select::make('charge_to')
                        ->label('Charged to')
                        ->options(FeeChargeTo::class)
                        ->placeholder('All students'),
                    Checkbox::make('yearly')
                        ->label('Charged once a year')
                        ->helperText('E.g. ID: charged on the first semester enrolled in the school year only.'),
                    Checkbox::make('charged_once')
                        ->label('Charged only once')
                        ->helperText('Charged once even if several of its subjects are taken (e.g. laboratory deposit).'),
                    Checkbox::make('foreign_only')
                        ->label('Charged only to foreign nationals')
                        ->helperText('Students whose nationality is not Filipino.'),
                    Checkbox::make('is_optional')
                        ->label('Optional fee')
                        ->helperText('Not charged automatically; ticked per student on the Assessment page.'),
                    Checkbox::make('pay_at_cashier')
                        ->label('Paid at the cashier when needed')
                        ->helperText('Never assessed; picked on Payment > Other School Fees (e.g. books, uniforms, tours).')
                        ->visible(fn (Get $get) => self::category($get) === FeeCategory::OtherSchoolFee),
                    Checkbox::make('counts_as_tuition')
                        ->label('Set as tuition')
                        ->helperText('Counted and discounted as tuition (payment scheme discount).')
                        ->visible(fn (Get $get) => ! in_array(self::category($get), [FeeCategory::Tuition, null], true)),
                    TextInput::make('remarks')->maxLength(255)->columnSpan(['md' => 2]),
                    Toggle::make('is_active')->label('Active')->default(true),
                ]),
        ]);
    }

    private static function basis(Get $get): ?FeeBasis
    {
        $value = $get('basis');

        return $value instanceof FeeBasis ? $value : FeeBasis::tryFrom((string) $value);
    }

    private static function category(Get $get): ?FeeCategory
    {
        $value = $get('category');

        return $value instanceof FeeCategory ? $value : FeeCategory::tryFrom((string) $value);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query, $livewire) => self::applyScope($query->with(['schoolYear', 'program', 'gradeLevel', 'subject']), self::scopeOf($livewire)))
            ->defaultSort('name')
            // Pages of 25 (no "All": every course's fees at once is thousands of rows). A per-page choice saved
            // earlier that is no longer offered (e.g. "All") falls back to 25.
            ->paginated([10, 25, 50, 100])
            ->defaultPaginationPageOption(25)
            ->enforcePaginationPageOptions()
            ->groups([
                Group::make('grade_level_id')
                    ->label('Year level')
                    ->getKeyFromRecordUsing(fn (Fee $record) => $record->grade_level_id.'-'.($record->gradeLevel?->department === Department::SeniorHigh ? $record->program_id : ''))
                    ->getTitleFromRecordUsing(fn (Fee $record) => ($record->gradeLevel?->name ?? 'All year')
                        .($record->gradeLevel?->department === Department::SeniorHigh && $record->program ? ' - '.$record->program->name : ''))
                    ->orderQueryUsing(fn (Builder $query, string $direction) => $query->orderByRaw('grade_level_id is not null')->orderBy('grade_level_id', $direction)
                        // In a year level: the "All courses" fees first, then each course by code.
                        ->orderByRaw('fees.program_id is not null')->orderBy(Program::query()->select('code')->whereColumn('programs.id', 'fees.program_id')))
                    // The group's subtotal: its year level ("All year" = none) and, for a Senior High strand, the strand.
                    ->scopeQueryByKeyUsing(function (Builder $query, string $key) {
                        [$level, $strand] = array_pad(explode('-', $key, 2), 2, '');

                        return $query->when($level === '', fn ($q) => $q->whereNull('fees.grade_level_id'), fn ($q) => $q->where('fees.grade_level_id', (int) $level))
                            ->when($strand !== '', fn ($q) => $q->where('fees.program_id', (int) $strand));
                    }),
            ])
            ->defaultGroup('grade_level_id')
            ->columns([
                TextColumn::make('name')->label('Fee name')->searchable()->sortable()->weight('bold')->wrap()->extraHeaderAttributes(['style' => 'min-width: 16rem'])
                    ->description(fn (Fee $record) => $record->handsOnLabel()),
                // The fee's course (and major), so fees of the same name can be told apart; blank = the "All courses" list.
                TextColumn::make('program.code')->label('Course')->placeholder('All courses')->wrap()
                    ->formatStateUsing(fn ($state, Fee $record) => $record->program ? TuitionListService::label($record->program) : $state)
                    ->searchable(query: fn (Builder $query, string $search) => $query->whereHas('program', fn (Builder $p) => $p->where('code', 'like', "%{$search}%")->orWhere('major', 'like', "%{$search}%")))
                    ->sortable(),
                TextColumn::make('amount')->label('Fee')->money('PHP')->sortable()->alignEnd()
                    ->summarize(Sum::make()->label('Total')->money('PHP')),
                TextColumn::make('basis')->label('Charge type')->badge()->color('gray')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('term_type')->label('Sem')->badge()->color('gray')->placeholder('All'),
                TextColumn::make('charge_to')->label('Charged to')->badge()->color('info')
                    ->formatStateUsing(fn (?FeeChargeTo $state) => $state?->shortLabel())->placeholder('All'),
                IconColumn::make('charged_once')->label('Once')->icon(fn ($state) => $state ? Heroicon::OutlinedCheck : null)->color('success')->tooltip('Charged only once'),
                IconColumn::make('foreign_only')->label('Foreign')->icon(fn ($state) => $state ? Heroicon::OutlinedCheck : null)->color('success')->tooltip('Only foreign students'),
                IconColumn::make('yearly')->label('Yearly')->icon(fn ($state) => $state ? Heroicon::OutlinedCheck : null)->color('success')->tooltip('Charged once a year'),
                IconColumn::make('pay_at_cashier')->label('At cashier')->icon(fn ($state) => $state ? Heroicon::OutlinedCheck : null)->color('success')
                    ->tooltip('Paid at the cashier when needed, not assessed')->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('is_optional')->label('Optional')->icon(fn ($state) => $state ? Heroicon::OutlinedCheck : null)->color('success')->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('counts_as_tuition')->label('As tuition')->icon(fn ($state) => $state ? Heroicon::OutlinedCheck : null)->color('success')->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('is_active')->label('Active')->boolean(),
                TextColumn::make('remarks')->placeholder('-')->wrap()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('school_year_id')
                    ->label('School year')
                    ->options(fn () => SchoolYear::query()->orderByDesc('starts_on')->pluck('name', 'id'))
                    ->default(fn () => self::currentSchoolYearId())
                    ->selectablePlaceholder(false),
                SelectFilter::make('program_id')
                    ->label('Course / strand')
                    ->options(fn ($livewire) => self::courseOptions(self::scopeOf($livewire)))
                    // Blank = the fees of every course (with the Course column); "All courses (default list)" = only the fees without a course.
                    ->placeholder('All')
                    ->searchable()
                    // A Senior High year level ("Grade 11 - Tech Pro") already picks the strand.
                    ->query(fn (Builder $query, array $data, $livewire) => self::splitYearLevel(self::filterValue($livewire, 'grade_level_id'))[1]
                        ? $query
                        : match ($data['value'] ?? null) {
                            null, '' => $query,
                            self::DEFAULT_LIST => $query->whereNull('program_id'),
                            default => $query->where('program_id', $data['value']),
                        }),
                SelectFilter::make('grade_level_id')
                    ->label('Year level')
                    ->options(fn ($livewire) => [self::ALL => 'All year only'] + self::yearLevelOptions(scope: self::scopeOf($livewire)))
                    ->searchable()
                    ->query(function (Builder $query, array $data) {
                        if (($data['value'] ?? null) === self::ALL) {
                            return $query->whereNull('grade_level_id');
                        }
                        [$level, $program] = self::splitYearLevel($data['value'] ?? null);

                        return $query->when($level, fn ($q) => $q->where('grade_level_id', $level))
                            ->when($program, fn ($q) => $q->where('program_id', $program));
                    }),
                SelectFilter::make('term_type')
                    ->label('Semester')
                    ->options(fn () => [self::ALL => 'All semesters only', ...collect(TermType::cases())->mapWithKeys(fn (TermType $t) => [$t->value => $t->getLabel()])->all()])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        null, '' => $query,
                        self::ALL => $query->whereNull('term_type'),
                        default => $query->where('term_type', $data['value']),
                    }),
                TrashedFilter::make(),
            ], layout: FiltersLayout::AboveContent)
            ->filtersFormColumns(['default' => 1, 'md' => 5])
            ->recordActions([
                EditAction::make()->modalWidth('5xl'),
                ReplicateAction::make()
                    ->label('Copy')
                    ->modalWidth('5xl')
                    ->excludeAttributes(['deleted_at'])
                    ->schema(fn (Schema $schema) => self::form($schema)),
                DeleteAction::make(),
                RestoreAction::make(),
            ])
            ->emptyStateHeading('No fees in this list')
            ->emptyStateDescription(fn ($livewire) => ($v = self::filterValue($livewire, 'program_id')) && $v !== self::DEFAULT_LIST
                ? 'This course has no fees of its own in this tab, so it is charged the "All courses (default list)" fees. Add fees or use "Copy fees from another course" to give it its own list.'
                : 'Add fees with "New fee".');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageCollegeFees::route('/college'),
            'basic-education' => ManageBasicEducationFees::route('/basic-education'),
            'tuition-list' => TuitionList::route('/tuition-list'),
        ];
    }
}
