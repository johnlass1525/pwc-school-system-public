<?php

namespace App\Modules\Registrar\Filament\Resources\Programs;

use App\Modules\Accounts\Support\ChecksPageAccess;
use App\Modules\Registrar\Enums\ClassSchedule;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Filament\Resources\Programs\Pages\ManagePrograms;
use App\Modules\Registrar\Models\Program;
use App\Support\Filament\InSidebarSection;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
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

/** Senior High strands and college degree programs. */
class ProgramResource extends Resource
{
    use ChecksPageAccess;
    use InSidebarSection;

    protected static ?string $model = Program::class;

    protected static ?string $modelLabel = 'program / strand';

    protected static ?string $pluralModelLabel = 'programs & strands';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected static string|UnitEnum|null $navigationGroup = 'Registrar';

    /** In the Curriculum dropdown of the Registrar menu (SidebarSection). */
    protected static ?string $navigationParentItem = 'Curriculum';

    protected static ?int $navigationSort = 10;

    protected static ?string $navigationLabel = 'Courses & Strands';

    protected static ?string $recordTitleAttribute = 'name';

    public const CLASSIFICATIONS = ['Associate', 'Baccalaureate', 'CPCD', 'Diploma', 'TVET', 'Vocational', 'Senior High School'];

    public const OFFERINGS = ['College', 'Senior High School', 'Technical Vocational Education and Training', 'Lithan'];

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('code')->required()->maxLength(60)->unique(ignoreRecord: true)->placeholder('BSIT, BSBA MM, ACADEMICS'),
                TextInput::make('name')->required()->maxLength(255),
                TextInput::make('major')->maxLength(150),
                Select::make('classification')->options(array_combine(self::CLASSIFICATIONS, self::CLASSIFICATIONS)),
                Select::make('offering')->label('College offering')->options(array_combine(self::OFFERINGS, self::OFFERINGS)),
                Select::make('class_schedule')->label('Class')->options(ClassSchedule::class),
                Select::make('department')
                    ->options([
                        Department::SeniorHigh->value => Department::SeniorHigh->getLabel().' (strand)',
                        Department::College->value => Department::College->getLabel().' (degree program)',
                    ])
                    ->required(),
                Toggle::make('is_active')->label('Active')->default(true),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('code')
            ->columns([
                TextColumn::make('code')->searchable()->sortable()->weight('bold'),
                TextColumn::make('name')->searchable()->wrap()->description(fn (Program $record) => $record->major ? "Major: {$record->major}" : null),
                TextColumn::make('classification')->badge()->color('gray')->placeholder('-')->toggleable(),
                TextColumn::make('offering')->label('Offering')->placeholder('-')->toggleable(),
                TextColumn::make('class_schedule')->label('Class')->badge()->placeholder('-'),
                TextColumn::make('department')->badge()->color('gray'),
                IconColumn::make('is_active')->label('Active')->boolean(),
            ])
            ->filters([
                SelectFilter::make('department')->options([
                    Department::SeniorHigh->value => Department::SeniorHigh->getLabel(),
                    Department::College->value => Department::College->getLabel(),
                ]),
                SelectFilter::make('offering')->options(array_combine(self::OFFERINGS, self::OFFERINGS)),
                SelectFilter::make('class_schedule')->label('Class')->options(ClassSchedule::class),
                SelectFilter::make('is_active')->label('Active')->options(['1' => 'Active', '0' => 'Inactive']),
                TrashedFilter::make(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
                RestoreAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManagePrograms::route('/'),
        ];
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }
}
