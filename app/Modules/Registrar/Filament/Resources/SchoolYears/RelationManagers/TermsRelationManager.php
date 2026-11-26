<?php

namespace App\Modules\Registrar\Filament\Resources\SchoolYears\RelationManagers;

use App\Modules\Registrar\Enums\TermType;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;

class TermsRelationManager extends RelationManager
{
    protected static string $relationship = 'terms';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                DatePicker::make('starts_on'),
                DatePicker::make('ends_on')->after('starts_on'),
                Toggle::make('enrollment_open')->label('Enrollment open'),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->description('Full year is for Nursery to Grade 10. Semesters and summer are for Senior High and College.')
            ->recordTitle(fn ($record) => $record->type->getLabel())
            ->defaultSort('id')
            ->paginated(false)
            ->columns([
                TextColumn::make('type')->label('Term')->formatStateUsing(fn (TermType $state) => $state->getLabel()),
                TextColumn::make('starts_on')->date()->placeholder('-'),
                TextColumn::make('ends_on')->date()->placeholder('-'),
                ToggleColumn::make('enrollment_open')->label('Enrollment open'),
                TextColumn::make('enrollments_count')->counts('enrollments')->label('Enrolled'),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }
}
