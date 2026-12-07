<?php

namespace App\Modules\Registrar\Filament\Resources\Subjects;

use App\Modules\Accounts\Support\ChecksPageAccess;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Filament\Resources\Subjects\Pages\ManageSubjects;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Services\SubjectEquivalenceService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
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
use App\Support\Filament\InSidebarSection;

class SubjectResource extends Resource
{
    use InSidebarSection;
    use ChecksPageAccess;

    protected static ?string $model = Subject::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    protected static string|UnitEnum|null $navigationGroup = 'Registrar';

    /** In the Registrar setup dropdown of the Registrar menu (SidebarSection). */
    protected static ?string $navigationParentItem = 'Registrar setup';

    protected static ?int $navigationSort = 40;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components(self::subjectFields());
    }

    /**
     * Subject fields, also used to add a new subject from the curriculum builder.
     * Pass a department to fix it (builder); otherwise it is chosen in the form.
     *
     * @return array<int, \Filament\Schemas\Components\Component>
     */
    public static function subjectFields(?Department $department = null): array
    {
        $hasUnits = fn (Get $get) => in_array($department ?? Department::fromState($get('department')), [Department::College, Department::SeniorHigh], true);
        $perLec = (float) config('curriculum.hours_per_lec_unit', 18);
        $perLab = (float) config('curriculum.hours_per_lab_unit', 18);

        return [
            TextInput::make('code')->label('Subject code')->required()->maxLength(30)->unique('subjects', 'code', ignoreRecord: true)->placeholder('ITCC 001'),
            TextInput::make('name')->label('Subject title')->required()->maxLength(255),
            Select::make('department')->options(Department::class)->required()->live()
                ->default($department?->value)->hidden($department !== null)->dehydratedWhenHidden(),
            TextInput::make('subject_group')
                ->label('Subject group')
                ->maxLength(100)
                ->datalist(fn () => collect(config('curriculum.subject_groups'))
                    ->merge(Subject::query()->whereNotNull('subject_group')->distinct()->pluck('subject_group'))
                    ->unique()->sort()->values()->all())
                ->placeholder('General Education Courses')
                ->visible($hasUnits),
            Select::make('shs_type')
                ->label('Subject type (SF10)')
                ->options(\App\Modules\Registrar\Enums\ShsSubjectType::class)
                ->placeholder('Not set')
                ->helperText('Senior High: Core, Applied, Specialized or Elective, printed on SF9 and SF10.')
                ->visible(fn (Get $get) => ($department ?? Department::fromState($get('department'))) === Department::SeniorHigh),
            Grid::make(4)->columnSpanFull()->visible($hasUnits)->schema([
                TextInput::make('lec_units')->label('Lec units')->numeric()->minValue(0)->maxValue(30)->step(0.5)->default(0)->live(onBlur: true)
                    ->afterStateUpdated(fn ($state, Set $set) => $set('lec_hours', round((float) $state * $perLec, 1))),
                TextInput::make('lab_units')->label('Lab units')->numeric()->minValue(0)->maxValue(30)->step(0.5)->default(0)->live(onBlur: true)
                    ->afterStateUpdated(fn ($state, Set $set) => $set('lab_hours', round((float) $state * $perLab, 1))),
                TextInput::make('lec_hours')->label('Lec hours')->numeric()->minValue(0)->maxValue(999)->default(0),
                TextInput::make('lab_hours')->label('Lab hours')->numeric()->minValue(0)->maxValue(999)->default(0),
            ]),
            TextInput::make('category')
                ->label('Subject category')
                ->maxLength(100)
                ->datalist(fn () => Subject::query()->whereNotNull('category')->distinct()->orderBy('category')->limit(500)->pluck('category')->all())
                ->placeholder('Lecture, Lec./Lab., or the hands-on category (e.g. PE 1)')
                ->visible($hasUnits),
            Grid::make(2)->visible($hasUnits)->schema([
                TextInput::make('min_students')->label('Min. students')->numeric()->integer()->minValue(0)->maxValue(999),
                TextInput::make('max_students')->label('Max. students per class')->numeric()->integer()->minValue(0)->maxValue(999),
            ]),
            Toggle::make('is_active')->label('Active')->default(true)->hidden($department !== null),
        ];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('code')
            ->columns([
                TextColumn::make('code')->searchable()->sortable(),
                TextColumn::make('name')->label('Title')->searchable()->sortable(),
                TextColumn::make('subject_group')->label('Group')->placeholder('-')->toggleable(),
                TextColumn::make('shs_type')->label('SHS type')->badge()->color('gray')->placeholder('-')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('category')->label('Category')->placeholder('-')->wrap()->toggleable(),
                TextColumn::make('class_size')->label('Min/Max')
                    ->state(fn (Subject $record) => $record->min_students || $record->max_students ? ($record->min_students ?? '-').'/'.($record->max_students ?? '-') : null)
                    ->placeholder('-')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('department')->badge()->color('gray'),
                TextColumn::make('lec_lab_hours')->label('Lec/Lab hour')
                    ->state(fn (Subject $record) => number_format((float) $record->lec_hours, 1).'/'.number_format((float) $record->lab_hours, 1)),
                TextColumn::make('lec_lab_units')->label('Lec/Lab unit')
                    ->state(fn (Subject $record) => number_format((float) $record->lec_units, 1).'/'.number_format((float) $record->lab_units, 1)),
                TextColumn::make('units')->label('Total units')->numeric(1)->sortable(),
                IconColumn::make('is_active')->label('Active')->boolean(),
            ])
            ->filters([
                SelectFilter::make('department')->options(Department::class),
                SelectFilter::make('subject_group')->label('Group')
                    ->options(fn () => Subject::query()->whereNotNull('subject_group')->distinct()->orderBy('subject_group')->pluck('subject_group', 'subject_group')),
                TrashedFilter::make(),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('equivalents')
                    ->label('Equivalents')
                    ->icon(Heroicon::OutlinedArrowsRightLeft)
                    ->color('gray')
                    ->authorize('update')
                    ->modalHeading(fn (Subject $record) => "Subjects equivalent to {$record->code}")
                    ->modalDescription('Passing one counts as passing the other, for prerequisites, the curriculum checklist and the subjects still to take (shiftees, students moved to a newer curriculum).')
                    ->fillForm(fn (Subject $record) => [
                        'equivalent_ids' => $record->equivalents()->pluck('subjects.id')->all(),
                        'notes' => $record->equivalents()->first()?->pivot->notes,
                    ])
                    ->schema([
                        Select::make('equivalent_ids')
                            ->label('Equivalent subjects')
                            ->multiple()
                            ->searchable()
                            ->getSearchResultsUsing(fn (string $search, Subject $record) => Subject::query()
                                ->whereKeyNot($record->id)
                                ->where(fn (Builder $q) => $q->where('code', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%"))
                                ->orderBy('code')->limit(50)->get()
                                ->mapWithKeys(fn (Subject $s) => [$s->id => "{$s->code} - {$s->name}"]))
                            ->getOptionLabelsUsing(fn (array $values) => Subject::query()->whereIn('id', $values)->get()
                                ->mapWithKeys(fn (Subject $s) => [$s->id => "{$s->code} - {$s->name}"])->all()),
                        TextInput::make('notes')->label('Basis')->maxLength(255)->placeholder('e.g. CHED memo, curriculum revision 2024'),
                    ])
                    ->action(fn (array $data, Subject $record) => app(SubjectEquivalenceService::class)
                        ->sync($record, $data['equivalent_ids'] ?? [], $data['notes'] ?? null)),
                DeleteAction::make(),
                RestoreAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageSubjects::route('/'),
        ];
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }
}
