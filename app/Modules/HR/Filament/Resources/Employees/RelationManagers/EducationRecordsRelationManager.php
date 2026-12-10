<?php

namespace App\Modules\HR\Filament\Resources\Employees\RelationManagers;

use App\Modules\HR\Filament\Pages\ServiceRecordAndEducation;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class EducationRecordsRelationManager extends EmployeeHistoryRelationManager
{
    protected const HISTORY_PAGE = ServiceRecordAndEducation::class;

    protected const HISTORY_SCREEN = 'education';

    protected static string $relationship = 'educationRecords';

    protected static ?string $title = 'Education';

    protected static string $createLabel = 'Add education record';

    public function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('school_name')->label('School / institution')->required()->trim()->maxLength(255),
            TextInput::make('education_level')->required()->maxLength(80)->datalist([
                'Elementary', 'Junior High', 'Senior High', 'Vocational / Technical', 'College', 'Graduate', 'Postgraduate',
            ]),
            TextInput::make('school_address')->label('School address')->trim()->maxLength(255)->columnSpanFull(),
            TextInput::make('degree_program')->label('Degree / program')->maxLength(255),
            TextInput::make('major')->maxLength(255),
            TextInput::make('year_started')->integer()->minValue(1900)->maxValue(9999),
            TextInput::make('year_ended')->integer()->minValue(1900)->maxValue(9999)
                ->gte(fn (Get $get): ?string => filled($get('year_started')) ? 'year_started' : null),
            TextInput::make('year_graduated')->label('Graduation year')->integer()->minValue(1900)->maxValue(9999)
                ->visible(fn (Get $get): bool => blank($get('graduated_on')))
                ->gte(fn (Get $get): ?string => filled($get('year_started')) ? 'year_started' : null),
            DatePicker::make('graduated_on')->label('Graduation date')->live(onBlur: true)
                ->minDate(fn (Get $get): string => sprintf('%04d-01-01', max(1900, (int) $get('year_started'))))
                ->maxDate('9999-12-31'),
            TextInput::make('honors_awards')->label('Honors / awards')->maxLength(255),
            Textarea::make('remarks')->maxLength(3000)->rows(3)->columnSpanFull(),
        ]);
    }

    public function table(Table $table): Table
    {
        return parent::table($table)->modelLabel('education record')->recordTitleAttribute('school_name')
            ->queryStringIdentifier('educationRecords')->defaultSort('year_graduated', 'desc')
            ->columns([
                TextColumn::make('school_name')->label('School / institution')->weight('medium')->searchable()->wrap(),
                TextColumn::make('education_level')->label('Level')->searchable(),
                TextColumn::make('degree_program')->label('Degree / program')->searchable()->wrap()->placeholder('-'),
                TextColumn::make('year_graduated')->label('Graduation year')->sortable()->placeholder('-'),
            ]);
    }
}
