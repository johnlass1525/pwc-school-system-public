<?php

namespace App\Modules\HR\Filament\Resources\Employees\RelationManagers;

use App\Modules\HR\Filament\Pages\PreviousEmploymentRecord;

use App\Modules\HR\Models\EmployeePreviousEmployment;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PreviousEmploymentsRelationManager extends EmployeeHistoryRelationManager
{
    protected const HISTORY_PAGE = PreviousEmploymentRecord::class;

    protected static string $relationship = 'previousEmployments';

    protected static ?string $title = 'Previous employers';

    protected static string $createLabel = 'Add previous employer';

    public function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('company_name')->required()->trim()->maxLength(255),
            TextInput::make('phone_number')->tel()->maxLength(40),
            Textarea::make('address')->rows(2)->maxLength(255)->columnSpanFull(),
            TextInput::make('position')->required()->trim()->maxLength(255),
            TextInput::make('office_department')->label('Office / department')->maxLength(255),
            TextInput::make('employment_status')->maxLength(80)
                ->datalist(['Full-time', 'Part-time', 'Regular', 'Probationary', 'Contractual', 'Temporary']),
            TextInput::make('salary')->label('Salary (PHP)')->prefix('₱')->numeric()->minValue(0)
                ->rules(['decimal:0,2', 'max:9999999999.99']),
            Checkbox::make('is_administrative')->label('Administrative position')->columnSpanFull(),
            DatePicker::make('started_on')->label('Date of employment'),
            DatePicker::make('ended_on')->label('Date of separation')
                ->afterOrEqual(fn (Get $get): ?string => filled($get('started_on')) ? 'started_on' : null),
            TextInput::make('probationary_period')->maxLength(255),
            TextInput::make('regular_period')->maxLength(255),
            Textarea::make('responsibilities')->label('Responsibilities / assignments')->maxLength(3000)->rows(3)->columnSpanFull(),
            Textarea::make('achievements')->label('Achievements / awards')->maxLength(3000)->rows(3)->columnSpanFull(),
            Textarea::make('reason_for_leaving')->maxLength(3000)->rows(3)->columnSpanFull(),
        ]);
    }

    public function table(Table $table): Table
    {
        return parent::table($table)->modelLabel('previous employer')->recordTitleAttribute('company_name')
            ->defaultSort('started_on', 'desc')
            ->columns([
                TextColumn::make('company_name')->label('Employer')->weight('medium')->searchable()->sortable()
                    ->description(fn (EmployeePreviousEmployment $record): ?string => $record->address)->wrap(),
                TextColumn::make('position')->searchable()->wrap()
                    ->description(fn (EmployeePreviousEmployment $record): ?string => $record->office_department),
                TextColumn::make('started_on')->label('From')->date('M j, Y')->sortable()->placeholder('-'),
                TextColumn::make('ended_on')->label('To')->date('M j, Y')->sortable()->placeholder('-'),
            ]);
    }
}
