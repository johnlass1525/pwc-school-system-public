<?php

namespace App\Modules\HR\Filament\Resources\Employees\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class AttendanceRelationManager extends RelationManager
{
    protected static string $relationship = 'attendanceLogs';

    protected static ?string $title = 'Attendance';

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('work_date', 'desc')
            ->columns([
                TextColumn::make('work_date')->label('Date')->date('D, M j, Y'),
                TextColumn::make('time_in')->time('g:i A')->placeholder('-'),
                TextColumn::make('time_out')->time('g:i A')->placeholder('-'),
                TextColumn::make('minutes_late')->label('Late (min)')->color(fn ($state) => $state > 0 ? 'danger' : null),
                TextColumn::make('minutes_undertime')->label('Undertime (min)')->color(fn ($state) => $state > 0 ? 'warning' : null),
                TextColumn::make('source')->badge()->color('gray'),
                TextColumn::make('remarks')->placeholder('-'),
            ]);
    }
}
