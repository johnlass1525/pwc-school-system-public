<?php

namespace App\Modules\HR\Filament\Resources\Employees\RelationManagers;

use App\Modules\HR\Filament\Pages\ServiceRecordAndEducation;

use App\Modules\HR\Models\EmployeeServiceRecord;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ServiceRecordsRelationManager extends EmployeeHistoryRelationManager
{
    protected const HISTORY_PAGE = ServiceRecordAndEducation::class;

    protected const HISTORY_SCREEN = 'service-record';

    protected static string $relationship = 'serviceRecords';

    protected static ?string $title = 'Service records';

    protected static string $createLabel = 'Add service record';

    public function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('position')->label('Position / assignment')->required()->trim()->maxLength(255),
            TextInput::make('office_department')->label('Office / department')->maxLength(255),
            TextInput::make('employment_status')->maxLength(80)
                ->datalist(['Full-time', 'Part-time', 'Regular', 'Probationary', 'Contractual', 'Temporary']),
            Checkbox::make('is_administrative')->label('Administrative position'),
            DatePicker::make('started_on')->label('Start date')->required(),
            DatePicker::make('ended_on')->label('End date')->afterOrEqual('started_on'),
            Textarea::make('responsibilities')->maxLength(3000)->rows(3)->columnSpanFull(),
            Textarea::make('remarks')->maxLength(3000)->rows(3)->columnSpanFull(),
        ]);
    }

    public function table(Table $table): Table
    {
        return parent::table($table)->modelLabel('service record')->recordTitleAttribute('position')
            ->queryStringIdentifier('serviceRecords')->defaultSort('started_on', 'desc')
            ->columns([
                TextColumn::make('position')->label('Position / assignment')->weight('medium')->searchable()->wrap()
                    ->description(fn (EmployeeServiceRecord $record): ?string => $record->office_department),
                TextColumn::make('employment_status')->label('Status')->placeholder('-'),
                TextColumn::make('started_on')->label('From')->date('M j, Y')->sortable(),
                TextColumn::make('ended_on')->label('To')->date('M j, Y')->sortable()->placeholder('Open-ended'),
            ]);
    }
}
