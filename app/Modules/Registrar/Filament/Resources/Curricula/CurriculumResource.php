<?php

namespace App\Modules\Registrar\Filament\Resources\Curricula;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\Program;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

/** Curriculum versions (prospectus) for Senior High strands and College programs. */
class CurriculumResource extends Resource
{
    protected static ?string $model = Curriculum::class;

    protected static ?string $modelLabel = 'curriculum';

    protected static ?string $pluralModelLabel = 'curricula';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string|UnitEnum|null $navigationGroup = 'Registrar setup';

    protected static ?int $navigationSort = 35;

    protected static ?string $recordTitleAttribute = 'name';

    /** @return array<string, array<int, string>> grouped "Senior High School" / "College" => [id => "BSEd - Bachelor of ..."] */
    public static function programOptions(): array
    {
        return Program::query()
            ->whereIn('department', [Department::SeniorHigh, Department::College])
            ->where('is_active', true)
            ->orderBy('code')
            ->get()
            ->groupBy(fn (Program $p) => $p->department->getLabel())
            ->map(fn ($group) => $group->mapWithKeys(fn (Program $p) => [$p->id => "{$p->code} - {$p->name}"])->all())
            ->all();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Select::make('program_id')
                    ->label('Program / strand')
                    ->options(fn () => self::programOptions())
                    ->required()
                    ->searchable()
                    ->disabledOn('edit'),
                TextInput::make('code')->required()->maxLength(30)->unique(ignoreRecord: true)->placeholder('BSED-2018'),
                TextInput::make('name')->required()->maxLength(255)->placeholder('BSEd Curriculum 2018'),
                TextInput::make('effective_school_year')
                    ->label('Effective school year')
                    ->placeholder('2018-2019')
                    ->regex('/^\d{4}-\d{4}$/')
                    ->helperText('First school year students were admitted under it.'),
                TextInput::make('reference')
                    ->label('CHED / DepEd reference')
                    ->placeholder('CMO No. 75 s. 2017')
                    ->maxLength(255),
                Toggle::make('is_active')
                    ->label('Open to new students')
                    ->default(true)
                    ->inline(false)
                    ->helperText('Turn off when a newer curriculum replaces it. Students already on it keep it.'),
                TextInput::make('notes')->maxLength(255)->columnSpanFull(),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Section::make()
                    ->columnSpan(2)
                    ->columns(3)
                    ->schema([
                        TextEntry::make('program.code')->label('Program / strand')
                            ->formatStateUsing(fn (Curriculum $record) => "{$record->program->code} - {$record->program->name}")
                            ->columnSpan(2),
                        TextEntry::make('is_active')->label('Status')->badge()
                            ->formatStateUsing(fn (bool $state) => $state ? 'Open to new students' : 'Closed')
                            ->color(fn (bool $state) => $state ? 'success' : 'gray'),
                        TextEntry::make('code')->weight('bold'),
                        TextEntry::make('effective_school_year')->label('Effective')->placeholder('-'),
                        TextEntry::make('reference')->label('CHED / DepEd reference')->placeholder('-'),
                        TextEntry::make('students_count')->label('Students on it')
                            ->state(fn (Curriculum $record) => $record->students()->count()),
                        TextEntry::make('total_units')->label('Total units')
                            ->state(fn (Curriculum $record) => number_format($record->totalUnits(), 1)),
                        TextEntry::make('notes')->placeholder('-'),
                    ]),
                Section::make('Units per term')
                    ->columnSpan(1)
                    ->schema([
                        RepeatableEntry::make('term_units')
                            ->hiddenLabel()
                            ->state(fn (Curriculum $record) => self::unitsPerTerm($record))
                            ->table([TableColumn::make('Term'), TableColumn::make('Subjects'), TableColumn::make('Units')])
                            ->schema([TextEntry::make('term'), TextEntry::make('subjects'), TextEntry::make('units')])
                            ->placeholder('No subjects yet'),
                    ]),
            ]);
    }

    /** @return array<int, array{term: string, subjects: int, units: string}> */
    public static function unitsPerTerm(Curriculum $curriculum): array
    {
        return $curriculum->subjects()
            ->with(['gradeLevel', 'subject'])
            ->get()
            ->sortBy(fn ($row) => [$row->gradeLevel->sort_order, $row->term_type->value === 'summer' ? 9 : $row->term_type->value])
            ->groupBy(fn ($row) => "{$row->gradeLevel->name} · {$row->term_type->getLabel()}")
            ->map(fn ($rows, $term) => [
                'term' => $term,
                'subjects' => $rows->count(),
                'units' => number_format($rows->sum(fn ($r) => (float) $r->subject->units), 1),
            ])
            ->values()
            ->all();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('program')->withCount(['subjects', 'students']))
            ->defaultSort('code')
            ->columns([
                TextColumn::make('program.code')->label('Program')->sortable()->searchable(),
                TextColumn::make('code')->searchable()->weight('bold'),
                TextColumn::make('name')->searchable(),
                TextColumn::make('effective_school_year')->label('Effective')->sortable()->placeholder('-'),
                TextColumn::make('reference')->label('Reference')->placeholder('-')->toggleable(),
                TextColumn::make('subjects_count')->label('Subjects'),
                TextColumn::make('students_count')->label('Students'),
                IconColumn::make('is_active')->label('Open')->boolean(),
            ])
            ->filters([
                SelectFilter::make('program_id')->label('Program')->options(fn () => self::programOptions()),
                TernaryFilter::make('is_active')->label('Open to new students'),
                TrashedFilter::make(),
            ])
            ->recordActions([ViewAction::make()->label('Prospectus'), EditAction::make()]);
    }

    public static function getRelations(): array
    {
        return [RelationManagers\ProspectusRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCurricula::route('/'),
            'create' => Pages\CreateCurriculum::route('/create'),
            'view' => Pages\ViewCurriculum::route('/{record}'),
            'edit' => Pages\EditCurriculum::route('/{record}/edit'),
        ];
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }
}
