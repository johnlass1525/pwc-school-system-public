<?php

namespace App\Modules\Registrar\Filament\Resources\Sections;

use App\Modules\Accounts\Support\ChecksPageAccess;
use App\Modules\Registrar\Enums\EnrollmentStatus;
use App\Modules\Registrar\Filament\Resources\Sections\Pages\CreateSection;
use App\Modules\Registrar\Filament\Resources\Sections\Pages\EditSection;
use App\Modules\Registrar\Filament\Resources\Sections\Pages\ListSections;
use App\Modules\Registrar\Filament\Resources\Sections\Pages\ViewSection;
use App\Modules\Registrar\Filament\Resources\Sections\RelationManagers\ClassListRelationManager;
use App\Modules\Registrar\Models\GradeLevel;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\SchoolYear;
use App\Modules\Registrar\Models\Section;
use App\Modules\Registrar\Enums\ClassSchedule;
use App\Modules\Registrar\Enums\Department;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class SectionResource extends Resource
{
    use ChecksPageAccess;

    protected static ?string $model = Section::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|UnitEnum|null $navigationGroup = 'Enrollment';

    protected static ?int $navigationSort = 20;

    protected static ?string $navigationLabel = 'Sections & class lists';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Select::make('school_year_id')
                    ->label('School year')
                    ->options(SchoolYear::query()->orderByDesc('starts_on')->pluck('name', 'id'))
                    ->default(fn () => SchoolYear::current()?->id)
                    ->required(),
                Select::make('grade_level_id')
                    ->label('Grade level')
                    ->options(GradeLevel::query()->orderBy('sort_order')->pluck('name', 'id'))
                    ->required()
                    ->live(),
                Select::make('program_id')
                    ->label('Program / strand')
                    ->placeholder('Any')
                    ->options(fn (Get $get) => Program::query()
                        ->where('department', GradeLevel::find($get('grade_level_id'))?->department)
                        ->pluck('code', 'id'))
                    ->visible(fn (Get $get) => (bool) GradeLevel::find($get('grade_level_id'))?->department->requiresProgram()),
                Select::make('class_schedule')
                    ->label('Class')
                    ->options(ClassSchedule::optionsFor(Department::College))
                    ->default(ClassSchedule::Regular->value)
                    ->required()
                    ->helperText('Evening students enroll in Evening sections.')
                    ->visible(fn (Get $get) => GradeLevel::find($get('grade_level_id'))?->department === Department::College),
                TextInput::make('name')->required()->maxLength(50)->placeholder('Rizal, A, BSEd 1-A'),
                Toggle::make('is_block')
                    ->label('Block section')
                    ->default(true)
                    ->inline(false)
                    ->helperText('Block: the full curriculum load for block-load students. Off: a non-block section offering subjects to irregular students.'),
                TextInput::make('adviser_name')->label('Adviser')->maxLength(255),
                TextInput::make('capacity')->numeric()->minValue(1)->default(40)->required(),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(4)
            ->components([
                TextEntry::make('schoolYear.name')->label('School year'),
                TextEntry::make('gradeLevel.name')->label('Grade level'),
                TextEntry::make('program.code')->label('Program / strand')->placeholder('-'),
                TextEntry::make('is_block')->label('Type')->formatStateUsing(fn ($state, Section $record) => $record->typeLabel())->badge(),
                TextEntry::make('class_schedule')->label('Class')->badge()
                    ->visible(fn (Section $record) => $record->gradeLevel?->department === Department::College),
                TextEntry::make('adviser_name')->label('Adviser')->placeholder('-'),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['schoolYear', 'gradeLevel', 'program'])
                ->withCount(['enrollments as enrolled_count' => fn (Builder $e) => $e->where('status', EnrollmentStatus::Enrolled)]))
            ->defaultSort('grade_level_id')
            ->columns([
                TextColumn::make('gradeLevel.name')->label('Grade level')->sortable(),
                TextColumn::make('name')->searchable()->weight('bold'),
                TextColumn::make('is_block')->label('Type')->badge()
                    ->formatStateUsing(fn ($state, Section $record) => $record->typeLabel())
                    ->color(fn ($state) => $state ? 'success' : 'warning'),
                TextColumn::make('class_schedule')->label('Class')->badge()
                    ->formatStateUsing(fn ($state, Section $record) => $record->gradeLevel?->department === Department::College ? $state->getLabel() : '-')
                    ->color(fn ($state) => $state === ClassSchedule::Evening ? 'info' : 'gray'),
                TextColumn::make('program.code')->label('Program')->placeholder('-'),
                TextColumn::make('adviser_name')->label('Adviser')->placeholder('-')->searchable(),
                TextColumn::make('enrolled_count')
                    ->label('Students')
                    ->formatStateUsing(fn ($state, Section $record) => "{$state} / {$record->capacity}")
                    ->color(fn ($state, Section $record) => $state >= $record->capacity ? 'danger' : null),
                TextColumn::make('schoolYear.name')->label('School year'),
            ])
            ->filters([
                SelectFilter::make('school_year_id')
                    ->label('School year')
                    ->options(SchoolYear::query()->orderByDesc('starts_on')->pluck('name', 'id'))
                    ->default(fn () => SchoolYear::current()?->id),
                SelectFilter::make('grade_level_id')
                    ->label('Grade level')
                    ->options(GradeLevel::query()->orderBy('sort_order')->pluck('name', 'id')),
                SelectFilter::make('is_block')->label('Type')->options([1 => 'Block', 0 => 'Non-block']),
                SelectFilter::make('class_schedule')->label('Class (College)')->options(ClassSchedule::optionsFor(Department::College)),
            ])
            ->recordActions([
                ViewAction::make()->label('Class list'),
                EditAction::make(),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            ClassListRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSections::route('/'),
            'create' => CreateSection::route('/create'),
            'view' => ViewSection::route('/{record}'),
            'edit' => EditSection::route('/{record}/edit'),
        ];
    }
}
