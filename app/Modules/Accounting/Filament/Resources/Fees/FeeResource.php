<?php

namespace App\Modules\Accounting\Filament\Resources\Fees;

use App\Modules\Accounting\Enums\FeeBasis;
use App\Modules\Accounting\Enums\FeeCategory;
use App\Modules\Accounting\Enums\FeeChargeTo;
use App\Modules\Accounting\Filament\Resources\Fees\Pages\ManageFees;
use App\Modules\Accounting\Models\Fee;
use App\Modules\Accounts\Support\ChecksPageAccess;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\GradeLevel;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\SchoolYear;
use App\Modules\Registrar\Models\Subject;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ReplicateAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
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

/**
 * Fee maintenance, set up per course / strand: pick the school year and course, then keep its own list of
 * tuition, miscellaneous fees and other charges (subject / hands-on fees are other charges linked to a subject).
 * "All courses (default list)" holds the fees of courses that have no list of their own in a category.
 */
class FeeResource extends Resource
{
    use ChecksPageAccess;

    /** Course filter value for fees without a course (the default list). */
    public const DEFAULT_LIST = 'default';

    /** Year level / semester filter value for fees set to all. */
    public const ALL = 'all';

    protected static ?string $model = Fee::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static string|UnitEnum|null $navigationGroup = 'Fee maintenance';

    protected static ?int $navigationSort = 10;

    protected static ?string $navigationLabel = 'Fees';

    protected static ?string $modelLabel = 'fee';

    protected static ?string $recordTitleAttribute = 'name';

    public static function currentSchoolYearId(): ?int
    {
        return SchoolYear::query()->where('is_current', true)->value('id') ?? SchoolYear::query()->latest('starts_on')->value('id');
    }

    /** @return array<string, string> course filter / copy options: default list first, then "BSIT - Bachelor of ..." */
    public static function courseOptions(): array
    {
        // "+" keeps the program ids as keys (spreading "..." would renumber them 0, 1, 2...).
        return [self::DEFAULT_LIST => 'All courses (default list)']
            + Program::query()->orderBy('department')->orderBy('code')->get()
                ->mapWithKeys(fn (Program $p) => [$p->id => "{$p->code} - {$p->name}"])->all();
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
                        ->options(fn () => Program::query()->orderBy('department')->orderBy('code')->get()->mapWithKeys(fn (Program $p) => [$p->id => "{$p->code} - {$p->name}"]))
                        ->default(fn ($livewire) => ($v = self::filterValue($livewire, 'program_id')) && $v !== self::DEFAULT_LIST ? (int) $v : null)
                        ->searchable()
                        ->live()
                        ->afterStateUpdated(fn (Set $set, $state) => $state ? $set('department', Program::query()->find($state)?->department) : null)
                        ->columnSpan(2),
                    Select::make('department')
                        ->options(Department::class)
                        ->placeholder('All departments')
                        ->default(fn ($livewire) => ($v = self::filterValue($livewire, 'program_id')) && $v !== self::DEFAULT_LIST ? Program::query()->find($v)?->department : null)
                        ->disabled(fn (Get $get) => filled($get('program_id')))
                        ->dehydrated()
                        ->live(),
                    Select::make('grade_level_id')
                        ->label('Year level')
                        ->placeholder('All year')
                        ->default(fn ($livewire) => ($v = self::filterValue($livewire, 'grade_level_id')) && $v !== self::ALL ? (int) $v : null)
                        ->options(fn (Get $get) => GradeLevel::query()
                            ->when($get('department'), fn ($q, $d) => $q->where('department', $d instanceof Department ? $d->value : $d))
                            ->orderBy('sort_order')->pluck('name', 'id')),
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
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['schoolYear', 'program', 'gradeLevel', 'subject']))
            ->defaultSort('name')
            ->paginated([25, 50, 100, 'all'])
            ->defaultPaginationPageOption(100)
            ->groups([
                Group::make('grade_level_id')
                    ->label('Year level')
                    ->getTitleFromRecordUsing(fn (Fee $record) => $record->gradeLevel?->name ?? 'All year')
                    ->orderQueryUsing(fn (Builder $query, string $direction) => $query->orderByRaw('grade_level_id is not null')->orderBy('grade_level_id', $direction)),
            ])
            ->defaultGroup('grade_level_id')
            ->columns([
                TextColumn::make('name')->label('Fee name')->searchable()->sortable()->weight('bold')->wrap()->extraHeaderAttributes(['style' => 'min-width: 16rem'])
                    ->description(fn (Fee $record) => $record->handsOnLabel()),
                TextColumn::make('amount')->label('Fee')->money('PHP')->sortable()->alignEnd()
                    ->summarize(Sum::make()->label('Total')->money('PHP')),
                TextColumn::make('basis')->label('Charge type')->badge()->color('gray')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('term_type')->label('Sem')->badge()->color('gray')->placeholder('All'),
                TextColumn::make('charge_to')->label('Charged to')->badge()->color('info')
                    ->formatStateUsing(fn (?FeeChargeTo $state) => $state?->shortLabel())->placeholder('All'),
                IconColumn::make('charged_once')->label('Once')->icon(fn ($state) => $state ? Heroicon::OutlinedCheck : null)->color('success')->tooltip('Charged only once'),
                IconColumn::make('foreign_only')->label('Foreign')->icon(fn ($state) => $state ? Heroicon::OutlinedCheck : null)->color('success')->tooltip('Only foreign students'),
                IconColumn::make('yearly')->label('Yearly')->icon(fn ($state) => $state ? Heroicon::OutlinedCheck : null)->color('success')->tooltip('Charged once a year'),
                IconColumn::make('is_optional')->label('Optional')->icon(fn ($state) => $state ? Heroicon::OutlinedCheck : null)->color('success')->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('counts_as_tuition')->label('As tuition')->icon(fn ($state) => $state ? Heroicon::OutlinedCheck : null)->color('success')->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('is_active')->label('Active')->boolean(),
                TextColumn::make('remarks')->placeholder('-')->wrap()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('program.code')->label('Course')->placeholder('All courses')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('school_year_id')
                    ->label('School year')
                    ->options(fn () => SchoolYear::query()->orderByDesc('starts_on')->pluck('name', 'id'))
                    ->default(fn () => self::currentSchoolYearId())
                    ->selectablePlaceholder(false),
                SelectFilter::make('program_id')
                    ->label('Course / strand')
                    ->options(fn () => self::courseOptions())
                    ->default(self::DEFAULT_LIST)
                    ->searchable()
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        null, '' => $query,
                        self::DEFAULT_LIST => $query->whereNull('program_id'),
                        default => $query->where('program_id', $data['value']),
                    }),
                SelectFilter::make('grade_level_id')
                    ->label('Year level')
                    ->options(fn () => [self::ALL => 'All year only'] + GradeLevel::query()->orderBy('sort_order')->pluck('name', 'id')->all())
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        null, '' => $query,
                        self::ALL => $query->whereNull('grade_level_id'),
                        default => $query->where('grade_level_id', $data['value']),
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
        return ['index' => ManageFees::route('/')];
    }
}
