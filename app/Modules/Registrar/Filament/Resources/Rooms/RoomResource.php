<?php

namespace App\Modules\Registrar\Filament\Resources\Rooms;

use App\Modules\Accounts\Support\ChecksPageAccess;
use App\Modules\Registrar\Enums\ClassComponent;
use App\Modules\Registrar\Models\Room;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

class RoomResource extends Resource
{
    use ChecksPageAccess;

    protected static ?string $model = Room::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHomeModern;

    protected static string|UnitEnum|null $navigationGroup = 'Registrar setup';

    protected static ?int $navigationSort = 50;

    protected static ?string $recordTitleAttribute = 'code';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('code')->label('Room no.')->required()->maxLength(30)->unique(ignoreRecord: true)->placeholder('201, CL-1'),
            TextInput::make('name')->maxLength(255)->placeholder('Computer Laboratory 1'),
            TextInput::make('building')->maxLength(100),
            TextInput::make('capacity')->numeric()->minValue(1),
            ToggleButtons::make('type')->options(ClassComponent::class)->default(ClassComponent::Lec->value)->inline()->required(),
            Toggle::make('is_active')->label('Available')->default(true)->inline(false),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('code')
            ->columns([
                TextColumn::make('code')->label('Room no.')->searchable()->sortable()->weight('bold'),
                TextColumn::make('name')->searchable()->placeholder('-'),
                TextColumn::make('building')->placeholder('-'),
                TextColumn::make('capacity')->placeholder('-'),
                TextColumn::make('type')->badge()->color('gray'),
                IconColumn::make('is_active')->label('Available')->boolean(),
            ])
            ->filters([TrashedFilter::make()])
            ->recordActions([EditAction::make(), DeleteAction::make(), RestoreAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageRooms::route('/')];
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }
}
