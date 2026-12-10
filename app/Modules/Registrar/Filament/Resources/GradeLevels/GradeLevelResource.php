<?php

namespace App\Modules\Registrar\Filament\Resources\GradeLevels;

use App\Modules\Accounts\Support\ChecksPageAccess;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Filament\Resources\GradeLevels\Pages\CreateGradeLevel;
use App\Modules\Registrar\Filament\Resources\GradeLevels\Pages\EditGradeLevel;
use App\Modules\Registrar\Filament\Resources\GradeLevels\Pages\ListGradeLevels;
use App\Modules\Registrar\Filament\Resources\GradeLevels\RelationManagers\CurriculumSubjectsRelationManager;
use App\Modules\Registrar\Models\GradeLevel;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use UnitEnum;
use App\Support\Filament\InSidebarSection;

class GradeLevelResource extends Resource
{
    use InSidebarSection;
    use ChecksPageAccess;

    protected static ?string $model = GradeLevel::class;

    protected static ?string $navigationLabel = 'Grade/Year levels';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQueueList;

    protected static string|UnitEnum|null $navigationGroup = 'Registrar';

    /** In the Curriculum dropdown of the Registrar menu (SidebarSection), right below Courses & Strands. */
    protected static ?string $navigationParentItem = 'Curriculum';

    protected static ?int $navigationSort = 15;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(4)
            ->components([
                TextInput::make('code')->required()->maxLength(20)->unique(ignoreRecord: true),
                TextInput::make('name')->required()->maxLength(50),
                Select::make('department')->options(Department::class)->required(),
                TextInput::make('sort_order')->numeric()->default(0),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->defaultGroup(Group::make('department')->getTitleFromRecordUsing(fn (GradeLevel $record) => $record->department->getLabel()))
            ->paginated(false)
            ->columns([
                TextColumn::make('name')->searchable(),
                TextColumn::make('code')->color('gray'),
                TextColumn::make('curriculum_subjects_count')
                    ->label('Subjects')
                    ->counts(['curriculumSubjects' => fn ($query) => $query->whereNull('curriculum_id')])
                    ->formatStateUsing(fn ($state, GradeLevel $record) => $record->department->requiresProgram() ? 'Per curriculum' : $state),
            ])
            ->recordActions([
                EditAction::make()->label(fn (GradeLevel $record) => $record->department->requiresProgram() ? 'Edit' : 'Subjects'),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            CurriculumSubjectsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListGradeLevels::route('/'),
            'create' => CreateGradeLevel::route('/create'),
            'edit' => EditGradeLevel::route('/{record}/edit'),
        ];
    }
}
