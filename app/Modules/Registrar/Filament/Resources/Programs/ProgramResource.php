<?php

namespace App\Modules\Registrar\Filament\Resources\Programs;

use App\Modules\Accounts\Support\ChecksPageAccess;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Filament\Resources\Programs\Pages\ManagePrograms;
use App\Modules\Registrar\Models\Program;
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

    protected static ?string $model = Program::class;

    protected static ?string $modelLabel = 'program / strand';

    protected static ?string $pluralModelLabel = 'programs & strands';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected static string|UnitEnum|null $navigationGroup = 'Registrar setup';

    protected static ?int $navigationSort = 30;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('code')->required()->maxLength(20)->unique(ignoreRecord: true)->placeholder('STEM, BSEd'),
                TextInput::make('name')->required()->maxLength(255),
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
                TextColumn::make('code')->searchable()->sortable(),
                TextColumn::make('name')->searchable(),
                TextColumn::make('department')->badge()->color('gray'),
                IconColumn::make('is_active')->label('Active')->boolean(),
            ])
            ->filters([
                SelectFilter::make('department')->options([
                    Department::SeniorHigh->value => Department::SeniorHigh->getLabel(),
                    Department::College->value => Department::College->getLabel(),
                ]),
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
