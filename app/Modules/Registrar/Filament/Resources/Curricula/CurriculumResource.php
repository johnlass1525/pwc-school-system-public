<?php

namespace App\Modules\Registrar\Filament\Resources\Curricula;

use App\Modules\Accounts\Support\ChecksPageAccess;
use App\Modules\Registrar\Enums\ClassSchedule;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\Program;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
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
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use UnitEnum;
use App\Support\Filament\InSidebarSection;

/** Curriculum versions (prospectus) for Senior High strands and College programs. */
class CurriculumResource extends Resource
{
    use InSidebarSection;
    use ChecksPageAccess;

    protected static ?string $model = Curriculum::class;

    protected static ?string $modelLabel = 'curriculum';

    /** Shown as "Curriculum" in the menu and on the list (user request 2026-12-04). */
    protected static ?string $pluralModelLabel = 'curriculum';

    protected static ?string $navigationLabel = 'Curriculum';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string|UnitEnum|null $navigationGroup = 'Registrar';

    /** In the Registrar setup dropdown of the Registrar menu (SidebarSection). */
    protected static ?string $navigationParentItem = 'Registrar setup';

    protected static ?int $navigationSort = 35;

    protected static ?string $recordTitleAttribute = 'name';

    /**
     * Courses with curricula, grouped "Senior High School" / "College" => [id => "BSEd - Bachelor of ..."].
     *
     * @param  int|null  $include  a program to list even when inactive (the record's current one)
     * @param  array<int, Department>|null  $departments  only these (default: Senior High and College)
     * @return array<string, array<int, string>>
     */
    public static function programOptions(?int $include = null, ?array $departments = null): array
    {
        return Program::query()
            ->whereIn('department', $departments ?? [Department::SeniorHigh, Department::College])
            ->where(fn ($q) => $q->where('is_active', true)->when($include, fn ($q) => $q->orWhere('id', $include)))
            ->orderBy('code')
            ->get()
            ->groupBy(fn (Program $p) => $p->department->getLabel())
            ->map(fn ($group) => $group->mapWithKeys(fn (Program $p) => [$p->id => "{$p->code} - {$p->name}"])->all())
            ->all();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Section::make()
                    ->columnSpan(2)
                    ->columns(2)
                    ->schema([
                        // College or Basic Education first; Basic Education then asks the department (Pre-Nursery to
                        // Grade 10 curricula have no course, Senior High curricula belong to a strand).
                        ToggleButtons::make('level')
                            ->label('Curriculum for')
                            ->options(['college' => 'College', 'bed' => 'Basic Education'])
                            ->inline()
                            ->required()
                            ->dehydrated(false)
                            ->live()
                            ->default(fn () => in_array(request()->query('level'), ['college', 'bed'], true) ? request()->query('level') : null)
                            ->afterStateHydrated(fn (ToggleButtons $component, ?Curriculum $record) => $record
                                ? $component->state($record->department === Department::College ? 'college' : 'bed') : null)
                            ->afterStateUpdated(function (Set $set) {
                                $set('department', null);
                                $set('program_id', null);
                            })
                            ->disabledOn('edit')
                            ->columnSpanFull(),
                        ToggleButtons::make('department')
                            ->label('Department')
                            ->options(self::basicEducationOptions())
                            ->inline()
                            ->required(fn (Get $get) => $get('level') === 'bed')
                            ->visible(fn (Get $get) => $get('level') === 'bed')
                            ->live()
                            ->afterStateUpdated(function (Set $set, $state) {
                                $set('program_id', null);
                                $set('class_schedule', ClassSchedule::defaultFor(Department::fromState($state))->value);
                            })
                            ->helperText(fn (Get $get) => self::isGradeSchool($get)
                                ? 'A new curriculum version for these grade levels, e.g. when DepEd changes the Grade 7 subjects. Students keep the curriculum they started with.'
                                : null)
                            ->disabledOn('edit')
                            ->columnSpanFull(),
                        Toggle::make('copy_grade_level_subjects')
                            ->label('Start with the current grade-level subjects')
                            ->helperText('Copies the subjects on Grade levels & subjects for this department; change them on Build.')
                            ->default(true)
                            ->dehydrated(false)
                            ->visible(fn (Get $get, string $operation) => $operation === 'create' && self::isGradeSchool($get))
                            ->columnSpanFull(),
                        Select::make('program_id')
                            ->label(fn (Get $get) => $get('level') === 'bed' ? 'Strand' : 'Course')
                            ->options(fn (Get $get, ?Curriculum $record) => match ($get('level')) {
                                'college' => self::programOptions($record?->program_id, [Department::College]),
                                'bed' => self::programOptions($record?->program_id, [Department::SeniorHigh]),
                                default => [],
                            })
                            ->visible(fn (Get $get) => $get('level') === 'college'
                                || ($get('level') === 'bed' && Department::fromState($get('department')) === Department::SeniorHigh))
                            ->required()
                            ->searchable()
                            ->live()
                            // Senior High uses Private / Public, college Regular / Evening.
                            ->afterStateUpdated(fn (Set $set, $state) => $set('class_schedule', ClassSchedule::defaultFor(self::departmentOf($state))->value))
                            ->disabledOn('edit')
                            ->columnSpanFull(),
                        TextInput::make('major')
                            ->label('Major')
                            ->maxLength(100)
                            ->placeholder('None')
                            ->datalist(fn (Get $get) => Curriculum::query()->where('program_id', $get('program_id'))
                                ->whereNotNull('major')->distinct()->pluck('major')->all())
                            ->visible(fn (Get $get) => ! self::isGradeSchool($get))
                            ->disabledOn('edit'),
                        ToggleButtons::make('class_schedule')
                            ->label('Class')
                            ->options(fn (Get $get) => ClassSchedule::optionsFor(self::chosenDepartment($get)))
                            ->default(ClassSchedule::Regular->value)
                            ->inline()
                            ->required()
                            ->disabledOn('edit')
                            ->helperText(fn (Get $get) => match (self::chosenDepartment($get)) {
                                Department::SeniorHigh => 'Private: students from a private school; Public: students from a public school (SHS voucher).',
                                Department::Preschool, Department::Elementary, Department::JuniorHigh => null,
                                default => 'Regular runs up to 4th year; Evening up to 5th year.',
                            }),
                        Grid::make(2)->schema([
                            TextInput::make('year_from')
                                ->label('Curriculum year')
                                ->numeric()->minValue(1990)->maxValue(2100)
                                ->required()
                                ->default(now()->year)
                                ->live(onBlur: true)
                                ->afterStateUpdated(fn ($state, Set $set) => $state ? $set('year_to', (int) $state + 1) : null),
                            TextInput::make('year_to')
                                ->label('to')
                                ->numeric()->minValue(1990)->maxValue(2100)
                                ->required()
                                ->default(now()->year + 1)
                                ->gt('year_from'),
                        ])->columnSpanFull(),
                        TextInput::make('reference')
                            ->label('CHED / DepEd reference')
                            ->placeholder('CMO No. 25 s. 2015')
                            ->maxLength(255),
                        Toggle::make('is_active')
                            ->label('Open to new students')
                            ->default(true)
                            ->inline(false)
                            ->helperText('Turn off when a newer curriculum replaces it. Students already on it keep it.'),
                        TextInput::make('code')->maxLength(30)->unique(ignoreRecord: true)
                            ->placeholder('Automatic, e.g. BSIT-2021'),
                        TextInput::make('name')->maxLength(255)
                            ->placeholder('Automatic, e.g. BSIT Curriculum 2021-2022'),
                        TextInput::make('notes')->maxLength(255)->columnSpanFull(),
                    ]),
                Section::make('Existing curriculum years')
                    ->columnSpan(1)
                    ->schema([
                        Text::make(fn (Get $get) => self::existingYears($get('program_id'), self::isGradeSchool($get) ? self::chosenDepartment($get) : null))
                            ->color('gray'),
                    ]),
            ]);
    }

    /** @return array<string, string> Basic Education departments with their grade levels */
    public static function basicEducationOptions(): array
    {
        return [
            Department::Preschool->value => 'Preschool (Pre-Nursery to Kinder)',
            Department::Elementary->value => 'Elementary (Grades 1-6)',
            Department::JuniorHigh->value => 'Junior High (Grades 7-10)',
            Department::SeniorHigh->value => 'Senior High (Grades 11-12, by strand)',
        ];
    }

    /** Basic Education, Pre-Nursery to Grade 10: a curriculum without a course. */
    private static function isGradeSchool(Get $get): bool
    {
        $department = Department::fromState($get('department'));

        return $get('level') === 'bed' && $department !== null && ! $department->requiresProgram();
    }

    /** The department the form is for: the course's, or the Basic Education department chosen. */
    private static function chosenDepartment(Get $get): ?Department
    {
        return self::departmentOf($get('program_id'))
            ?? ($get('level') === 'bed' ? Department::fromState($get('department')) : null);
    }

    private static function departmentOf(mixed $programId): ?Department
    {
        return $programId ? Program::query()->find($programId)?->department : null;
    }

    /** "2018 - 2019 · 2021 - 2022 (major in English)" links for the chosen course or grade-school department. */
    private static function existingYears(mixed $programId, ?Department $department = null): HtmlString|string
    {
        if (! $programId && ! $department) {
            return 'Choose a course to see its curricula.';
        }

        $curricula = Curriculum::query()
            ->when($programId, fn ($q) => $q->where('program_id', $programId), fn ($q) => $q->whereNull('program_id')->where('department', $department))
            ->orderBy('effective_school_year')->get();
        if ($curricula->isEmpty()) {
            return $programId ? 'None yet. This will be the first curriculum for this course.' : "None yet. This will be the first {$department->getLabel()} curriculum.";
        }

        return new HtmlString($curricula->map(fn (Curriculum $c) => sprintf(
            '<a href="%s" style="text-decoration: underline;">(%s)</a> %s%s%s',
            e(self::getUrl('view', ['record' => $c])),
            e($c->curriculum_year ?? $c->code),
            e($c->class_schedule->getLabel()),
            $c->major ? ' '.e("major in {$c->major}") : '',
            $c->is_active ? '' : ' <span style="opacity:.6">closed</span>',
        ))->implode('<br>'));
    }

    /**
     * Turn the form's year_from/year_to into effective_school_year and fill code/name if left empty.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function prepareForSave(array $data, ?Curriculum $record = null): array
    {
        $data['effective_school_year'] = "{$data['year_from']}-{$data['year_to']}";
        unset($data['year_from'], $data['year_to']);

        $programId = $record ? $record->program_id : ($data['program_id'] ?? null);
        $program = $programId ? Program::query()->withTrashed()->findOrFail($programId) : null;
        $department = $program?->department ?? $record?->department ?? Department::fromState($data['department'] ?? null);
        if (! $program && (! $department || $department->requiresProgram())) {
            throw ValidationException::withMessages(['data.program_id' => 'Choose the course or strand.']);
        }
        $major = $program ? ($data['major'] ?? $record?->major) : null;
        $schedule = ClassSchedule::tryFrom((string) (($data['class_schedule'] ?? null) instanceof ClassSchedule ? $data['class_schedule']->value : ($data['class_schedule'] ?? '')))
            ?? $record?->class_schedule ?? ClassSchedule::Regular;
        if (! in_array($schedule, ClassSchedule::forDepartment($department), true)) {
            $schedule = ClassSchedule::defaultFor($department);
        }
        if (! $record) {
            $data = [...$data, 'program_id' => $program?->id, 'department' => $department, 'major' => $major, 'class_schedule' => $schedule];
        }
        $owner = $program?->code ?? $department->getLabel();

        $suggested = Curriculum::suggestCodeAndName($program ?? $department, $major, $data['effective_school_year'], $schedule);
        $data['code'] = filled($data['code'] ?? null) ? $data['code'] : $suggested['code'];
        $data['name'] = filled($data['name'] ?? null) ? $data['name'] : $suggested['name'];

        $duplicate = Curriculum::query()
            ->when($program, fn ($q) => $q->where('program_id', $program->id), fn ($q) => $q->whereNull('program_id')->where('department', $department))
            ->where('class_schedule', $schedule)
            ->where('effective_school_year', $data['effective_school_year'])
            ->where(fn ($q) => filled($major) ? $q->where('major', $major) : $q->whereNull('major'))
            ->when($record, fn ($q) => $q->whereKeyNot($record->id))
            ->exists();
        if ($duplicate) {
            throw ValidationException::withMessages([
                'data.year_from' => "{$owner} already has a {$schedule->getLabel()} curriculum for {$data['effective_school_year']}".(filled($major) ? " (major in {$major})" : '').'.',
            ]);
        }

        if (Curriculum::query()->where('code', $data['code'])->when($record, fn ($q) => $q->whereKeyNot($record->id))->exists()) {
            throw ValidationException::withMessages(['data.code' => "Code {$data['code']} is already used; type a different one."]);
        }

        return $data;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(4)
            ->components([
                TextEntry::make('code')->weight('bold'),
                TextEntry::make('is_active')->label('Status')->badge()
                    ->formatStateUsing(fn (bool $state) => $state ? 'Open to new students' : 'Closed')
                    ->color(fn (bool $state) => $state ? 'success' : 'gray'),
                TextEntry::make('students_count')->label('Students on it')
                    ->state(fn (Curriculum $record) => $record->students()->count()),
                TextEntry::make('notes')->placeholder('-'),
                // The prospectus, laid out like the printed one.
                Section::make()->columnSpanFull()->schema([
                    View::make('registrar::filament.prospectus'),
                ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('program')->withCount(['subjects', 'students']))
            ->defaultSort('effective_school_year', 'desc')
            ->columns([
                // Pre-Nursery to Grade 10 curricula show their department instead of a course.
                TextColumn::make('program.code')->label('Course')->sortable()->searchable()
                    ->state(fn (Curriculum $record) => $record->program?->code ?? $record->department?->getLabel())
                    ->description(fn (Curriculum $record) => $record->program?->name ?? 'Basic Education'),
                TextColumn::make('major')->placeholder('-'),
                TextColumn::make('class_schedule')->label('Class')->badge()
                    ->color(fn (ClassSchedule $state) => $state === ClassSchedule::Evening ? 'warning' : 'gray'),
                TextColumn::make('effective_school_year')->label('Curriculum year')->sortable()
                    ->formatStateUsing(fn (Curriculum $record) => $record->curriculum_year)->placeholder('-'),
                TextColumn::make('code')->searchable()->toggleable(),
                TextColumn::make('reference')->label('Reference')->placeholder('-')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('subjects_count')->label('Subjects'),
                TextColumn::make('students_count')->label('Students'),
                IconColumn::make('is_active')->label('Open')->boolean(),
            ])
            ->filters([
                SelectFilter::make('program_id')->label('Course')->options(fn () => self::programOptions()),
                SelectFilter::make('class_schedule')->label('Class')->options(ClassSchedule::class),
                TernaryFilter::make('is_active')->label('Open to new students'),
                TrashedFilter::make(),
            ])
            ->recordActions([ViewAction::make()->label('Prospectus'), EditAction::make()->label('Build')]);
    }

    public static function getRelations(): array
    {
        return [RelationManagers\CurriculumSubjectsRelationManager::class];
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
