<?php

namespace App\Modules\Registrar\Filament\Resources\SchoolYears;

use App\Modules\Accounts\Support\ChecksPageAccess;
use App\Modules\Registrar\Filament\Resources\SchoolYears\Pages\CreateSchoolYear;
use App\Modules\Registrar\Filament\Resources\SchoolYears\Pages\EditSchoolYear;
use App\Modules\Registrar\Filament\Resources\SchoolYears\Pages\ListSchoolYears;
use App\Modules\Registrar\Filament\Resources\SchoolYears\RelationManagers\TermsRelationManager;
use App\Modules\Registrar\Models\SchoolYear;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class SchoolYearResource extends Resource
{
    use ChecksPageAccess;

    protected static ?string $model = SchoolYear::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static string|UnitEnum|null $navigationGroup = 'Registrar setup';

    protected static ?int $navigationSort = 10;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                TextInput::make('name')
                    ->required()
                    ->placeholder('2026-2027')
                    ->regex('/^\d{4}-\d{4}$/')
                    ->unique(ignoreRecord: true),
                DatePicker::make('starts_on')->required(),
                DatePicker::make('ends_on')->required()->after('starts_on'),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('starts_on', 'desc')
            ->columns([
                TextColumn::make('name')->searchable()->weight('bold'),
                TextColumn::make('starts_on')->date(),
                TextColumn::make('ends_on')->date(),
                IconColumn::make('is_current')->label('Current')->boolean(),
                TextColumn::make('terms_count')->counts('terms')->label('Terms'),
            ])
            ->recordActions([
                Action::make('makeCurrent')
                    ->label('Set as current')
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->visible(fn (SchoolYear $record) => ! $record->is_current)
                    ->authorize(fn (SchoolYear $record) => auth()->user()->can('update', $record))
                    ->requiresConfirmation()
                    ->action(fn (SchoolYear $record) => $record->makeCurrent()),
                EditAction::make(),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            TermsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSchoolYears::route('/'),
            'create' => CreateSchoolYear::route('/create'),
            'edit' => EditSchoolYear::route('/{record}/edit'),
        ];
    }
}
