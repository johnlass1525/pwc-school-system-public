<?php

namespace App\Modules\Accounting\Filament\Resources\ExcludedSubjects;

use App\Modules\Accounting\Filament\Resources\Fees\FeeResource;
use App\Modules\Accounting\Models\FeeExcludedSubject;
use App\Modules\Accounts\Support\ChecksPageAccess;
use App\Modules\Registrar\Models\SchoolYear;
use App\Modules\Registrar\Models\Subject;
use BackedEnum;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\ManageRecords;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Unique;
use UnitEnum;
use App\Support\Filament\InSidebarSection;

/** Excluded subjects in fee assessment: their units are not charged tuition. */
class ExcludedSubjectResource extends Resource
{
    use InSidebarSection;
    use ChecksPageAccess;

    protected static ?string $model = FeeExcludedSubject::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedNoSymbol;

    protected static string|UnitEnum|null $navigationGroup = 'Fees & Assessment';

    /** In the Fee maintenance dropdown of the Fees & Assessment menu (SidebarSection). */
    protected static ?string $navigationParentItem = 'Fee maintenance';

    protected static ?int $navigationSort = 20;

    protected static ?string $navigationLabel = 'Excluded subjects';

    protected static ?string $modelLabel = 'excluded subject';

    protected static ?string $slug = 'fee-excluded-subjects';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Select::make('school_year_id')->label('School year')->required()
                ->options(fn () => SchoolYear::query()->orderByDesc('starts_on')->pluck('name', 'id'))
                ->default(fn () => FeeResource::currentSchoolYearId()),
            Select::make('subject_id')->label('Subject')->required()->searchable()
                ->getSearchResultsUsing(fn (string $search) => Subject::query()
                    ->where(fn ($q) => $q->where('code', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%"))
                    ->orderBy('code')->limit(30)->get()->mapWithKeys(fn (Subject $s) => [$s->id => "{$s->code} - {$s->name}"]))
                ->getOptionLabelUsing(fn ($value) => ($s = Subject::withTrashed()->find($value)) ? "{$s->code} - {$s->name}" : null)
                ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule, Get $get) => $rule->where('school_year_id', $get('school_year_id')))
                ->validationMessages(['unique' => 'This subject is already excluded in this school year.']),
            TextInput::make('reason')->maxLength(255)->placeholder('Charged as a fixed fee (NSTP fee)'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['subject', 'schoolYear']))
            ->columns([
                TextColumn::make('subject.code')->label('Code')->searchable()->sortable()->weight('bold'),
                TextColumn::make('subject.name')->label('Subject')->searchable()->wrap(),
                TextColumn::make('subject.units')->label('Units')->numeric(1),
                TextColumn::make('reason')->placeholder('-')->wrap(),
                TextColumn::make('schoolYear.name')->label('School year'),
            ])
            ->filters([
                SelectFilter::make('school_year_id')->label('School year')
                    ->options(fn () => SchoolYear::query()->orderByDesc('starts_on')->pluck('name', 'id'))
                    ->default(fn () => FeeResource::currentSchoolYearId()),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->emptyStateHeading('No excluded subjects')
            ->emptyStateDescription('All carried units are charged tuition.');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageExcludedSubjects::route('/')];
    }
}
