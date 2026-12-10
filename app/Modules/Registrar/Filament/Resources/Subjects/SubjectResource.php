<?php

namespace App\Modules\Registrar\Filament\Resources\Subjects;

use App\Modules\Accounts\Support\ChecksPageAccess;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\ShsSubjectType;
use App\Modules\Registrar\Filament\Resources\Subjects\Pages\ManageSubjects;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Services\SubjectEquivalenceService;
use App\Modules\Students\Enums\Sex;
use App\Support\Filament\InSidebarSection;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

/**
 * Registrar setup > Subject Maintenance, like the old system's SUBJECTS MAINTENANCE PAGE: the entry form on top
 * (subject code and title, department, category and group, minimum / maximum students, gender specific) and the list
 * of existing subjects (code, name, category, group, encoded by, min / max students, gender, Edit, Delete), filtered by
 * department and by the first letter of the code, searchable, 15 a page, printable.
 */
class SubjectResource extends Resource
{
    use ChecksPageAccess;
    use InSidebarSection;

    protected static ?string $model = Subject::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    protected static string|UnitEnum|null $navigationGroup = 'Registrar';

    /** In the Curriculum dropdown of the Registrar menu (SidebarSection). */
    protected static ?string $navigationParentItem = 'Curriculum';

    protected static ?int $navigationSort = 20;

    protected static ?string $navigationLabel = 'Subject Maintenance';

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
     * @return array<int, Component>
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
                ->options(ShsSubjectType::class)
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
            Select::make('gender')->label('Gender specific (if applicable)')->options(Sex::class)->placeholder('Not applicable'),
            Toggle::make('is_active')->label('Active')->default(true)->hidden($department !== null),
        ];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->heading('List of existing subjects')
            ->description(fn (Table $table) => 'Total subjects: '.number_format($table->getQuery()->count()))
            ->modifyQueryUsing(fn (Builder $query) => $query->with('encoder'))
            ->defaultSort('code')
            ->paginated([15, 30, 50, 100])->defaultPaginationPageOption(15)
            ->searchPlaceholder('Subject code or name')
            ->columns([
                TextColumn::make('code')->label('Subject Code')->searchable()->sortable(),
                TextColumn::make('name')->label('Subject Name')->searchable()->sortable()->wrap(),
                TextColumn::make('category')->label('Subject Category')->placeholder('-')->wrap()->toggleable(),
                TextColumn::make('subject_group')->label('Subject Group')->placeholder('-')->wrap()->toggleable(),
                TextColumn::make('department')->badge()->color('gray')->toggleable(),
                TextColumn::make('encoder.name')->label('Encoded By')->placeholder('-')->toggleable(),
                TextColumn::make('min_students')->label('Min Stud')->alignCenter()->placeholder('-'),
                TextColumn::make('max_students')->label('Max Stud')->alignCenter()->placeholder('-'),
                TextColumn::make('gender')->label('Gender')->placeholder('-'),
                TextColumn::make('shs_type')->label('SHS type')->badge()->color('gray')->placeholder('-')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('lec_lab_units')->label('Lec/Lab unit')->toggleable(isToggledHiddenByDefault: true)
                    ->state(fn (Subject $record) => number_format((float) $record->lec_units, 1).'/'.number_format((float) $record->lab_units, 1)),
                TextColumn::make('units')->label('Total units')->numeric(1)->sortable()->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('is_active')->label('Active')->boolean()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('department')->options(Department::class),
                // "Display subjects with subject code starts with __ to __".
                Filter::make('code_starts')
                    ->label('Subject code starts with')
                    ->schema([
                        Grid::make(2)->schema([
                            Select::make('from')->label('Code starts with')->options(self::codeInitials()),
                            Select::make('to')->label('to')->options(self::codeInitials()),
                        ]),
                    ])
                    ->query(fn (Builder $query, array $data) => self::codeStartsBetween($query, $data['from'] ?? null, $data['to'] ?? null))
                    ->indicateUsing(fn (array $data) => filled($data['from'] ?? null) || filled($data['to'] ?? null)
                        ? 'Code starts with '.($data['from'] ?: $data['to']).(filled($data['to'] ?? null) && ($data['to'] !== ($data['from'] ?? null)) ? ' to '.$data['to'] : '')
                        : null),
                SelectFilter::make('subject_group')->label('Subject group')
                    ->options(fn () => Subject::query()->whereNotNull('subject_group')->distinct()->orderBy('subject_group')->pluck('subject_group', 'subject_group')),
                TrashedFilter::make(),
            ])
            ->headerActions([
                Action::make('print')
                    ->label('Print list')
                    ->icon(Heroicon::OutlinedPrinter)
                    ->color('gray')
                    ->url(fn ($livewire) => route('documents.subject-list', array_filter([
                        'department' => $livewire->tableFilters['department']['value'] ?? null,
                        'from' => $livewire->tableFilters['code_starts']['from'] ?? null,
                        'to' => $livewire->tableFilters['code_starts']['to'] ?? null,
                        'search' => $livewire->tableSearch ?: null,
                    ])), shouldOpenInNewTab: true),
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

    /** @return array<string, string> the letters and digits subject codes start with */
    public static function codeInitials(): array
    {
        $initials = [...range('A', 'Z'), ...range('0', '9')];

        return array_combine($initials, $initials);
    }

    /**
     * Subjects whose code starts with a letter (or digit) from $from to $to; one of them alone is that letter only.
     *
     * @param  Builder<Subject>  $query
     * @return Builder<Subject>
     */
    public static function codeStartsBetween(Builder $query, ?string $from, ?string $to): Builder
    {
        $from = filled($from) ? strtoupper($from) : null;
        $to = filled($to) ? strtoupper($to) : $from;
        $from ??= $to;
        if ($from === null) {
            return $query;
        }
        [$from, $to] = strcmp($from, $to) <= 0 ? [$from, $to] : [$to, $from];

        return $query->whereRaw('UPPER(SUBSTR(subjects.code, 1, 1)) BETWEEN ? AND ?', [$from, $to]);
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
