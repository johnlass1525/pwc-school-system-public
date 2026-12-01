<?php

namespace App\Modules\Accounting\Filament\Resources\Fees;

use App\Modules\Accounting\Enums\FeeBasis;
use App\Modules\Accounting\Enums\FeeCategory;
use App\Modules\Accounting\Filament\Resources\Fees\Pages\ManageFees;
use App\Modules\Accounting\Models\Fee;
use App\Modules\Accounts\Support\ChecksPageAccess;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Models\GradeLevel;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\SchoolYear;
use App\Modules\Registrar\Models\Subject;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

/**
 * Fee maintenance: the fee table of each school year (tuition, miscellaneous, other charges,
 * other school fees, school facilities fees).
 */
class FeeResource extends Resource
{
    use ChecksPageAccess;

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

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Fee')
                ->columns(['default' => 1, 'md' => 3])
                ->schema([
                    Select::make('school_year_id')
                        ->label('School year')
                        ->options(fn () => SchoolYear::query()->orderByDesc('starts_on')->pluck('name', 'id'))
                        ->default(fn () => self::currentSchoolYearId())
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
                        ->placeholder(fn (Get $get) => match (FeeCategory::tryFrom((string) ($get('category') instanceof FeeCategory ? $get('category')->value : $get('category')))) {
                            FeeCategory::Tuition => 'Tuition',
                            FeeCategory::Miscellaneous => 'Library fee',
                            FeeCategory::OtherCharge => 'Computer laboratory fee',
                            FeeCategory::OtherSchoolFee => 'ID / insurance',
                            FeeCategory::SchoolFacilities => 'Air-conditioning fee',
                            default => null,
                        }),
                    Select::make('basis')
                        ->label('Charged')
                        ->options(FeeBasis::class)
                        ->default(fn ($livewire) => ($livewire->activeTab ?? 'tuition') === 'tuition' ? FeeBasis::PerUnit->value : FeeBasis::Fixed->value)
                        ->required()
                        ->live(),
                    TextInput::make('amount')
                        ->label(fn (Get $get) => self::basis($get) === FeeBasis::PerUnit ? 'Rate per unit' : 'Amount')
                        ->numeric()->minValue(0)->maxValue(9999999999.99)->step(0.01)
                        ->prefix('₱')
                        ->required(),
                    Select::make('subject_id')
                        ->label('Subject')
                        ->helperText('Charged when the student carries this subject.')
                        ->searchable()
                        ->getSearchResultsUsing(fn (string $search) => Subject::query()
                            ->where(fn ($q) => $q->where('code', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%"))
                            ->orderBy('code')->limit(30)->get()->mapWithKeys(fn (Subject $s) => [$s->id => "{$s->code} - {$s->name}"]))
                        ->getOptionLabelUsing(fn ($value) => ($s = Subject::withTrashed()->find($value)) ? "{$s->code} - {$s->name}" : null)
                        ->visible(fn (Get $get) => self::basis($get) === FeeBasis::PerSubject)
                        ->required(fn (Get $get) => self::basis($get) === FeeBasis::PerSubject),
                ]),
            Section::make('Applies to')
                ->description('Leave blank for all students. When fees with the same name overlap, the most specific one is charged.')
                ->columns(['default' => 1, 'md' => 3])
                ->schema([
                    Select::make('department')->options(Department::class)->placeholder('All departments')->live(),
                    Select::make('program_id')
                        ->label('Course / strand')
                        ->placeholder('All courses')
                        ->options(fn (Get $get) => Program::query()
                            ->when($get('department'), fn ($q, $d) => $q->where('department', $d instanceof Department ? $d->value : $d))
                            ->orderBy('code')->get()->mapWithKeys(fn (Program $p) => [$p->id => "{$p->code} - {$p->name}"]))
                        ->searchable(),
                    Select::make('grade_level_id')
                        ->label('Year / grade level')
                        ->placeholder('All levels')
                        ->options(fn (Get $get) => GradeLevel::query()
                            ->when($get('department'), fn ($q, $d) => $q->where('department', $d instanceof Department ? $d->value : $d))
                            ->orderBy('sort_order')->pluck('name', 'id')),
                ]),
            Section::make('Options')
                ->columns(['default' => 1, 'md' => 2])
                ->schema([
                    Toggle::make('counts_as_tuition')
                        ->label('Set as tuition')
                        ->helperText('Counted and discounted as tuition (payment scheme discount).')
                        ->visible(fn (Get $get) => ! in_array(self::category($get), [FeeCategory::Tuition, null], true)),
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
            ->columns([
                TextColumn::make('name')->label('Fee')->searchable()->sortable()->weight('bold')
                    ->description(fn (Fee $record) => $record->subject ? "{$record->subject->code} - {$record->subject->name}" : null),
                TextColumn::make('category')->badge()->sortable()->toggleable(),
                TextColumn::make('basis')->label('Charged')->badge()->color('gray'),
                TextColumn::make('amount')->money('PHP')->sortable()->alignEnd(),
                TextColumn::make('applies_to')->label('Applies to')->state(fn (Fee $record) => $record->appliesToLabel())->wrap(),
                IconColumn::make('counts_as_tuition')->label('As tuition')->boolean()->toggleable(),
                IconColumn::make('is_active')->label('Active')->boolean(),
                TextColumn::make('schoolYear.name')->label('School year')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('school_year_id')
                    ->label('School year')
                    ->options(fn () => SchoolYear::query()->orderByDesc('starts_on')->pluck('name', 'id'))
                    ->default(fn () => self::currentSchoolYearId()),
                SelectFilter::make('department')->options(Department::class),
                SelectFilter::make('program_id')->label('Course / strand')->options(fn () => Program::query()->orderBy('code')->pluck('code', 'id')),
                TrashedFilter::make(),
            ])
            ->recordActions([
                EditAction::make()->modalWidth('4xl'),
                DeleteAction::make(),
                RestoreAction::make(),
            ])
            ->emptyStateHeading('No fees in this tab yet');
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
