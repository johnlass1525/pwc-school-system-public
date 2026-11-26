<?php

namespace App\Modules\HR\Filament\Resources\Employees\RelationManagers;

use App\Modules\HR\Enums\LeaveStatus;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class LeaveRequestsRelationManager extends RelationManager
{
    protected static string $relationship = 'leaveRequests';

    protected static ?string $title = 'Leave';

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('leaveType'))
            ->defaultSort('starts_on', 'desc')
            ->columns([
                TextColumn::make('leaveType.code')->label('Type'),
                TextColumn::make('starts_on')->date(),
                TextColumn::make('ends_on')->date(),
                TextColumn::make('days')->numeric(1),
                TextColumn::make('status')->badge(),
                TextColumn::make('reason')->placeholder('-')->limit(40),
                TextColumn::make('review_remarks')->label('Remarks')->placeholder('-')->limit(40),
            ])
            ->filters([
                SelectFilter::make('status')->options(LeaveStatus::class),
            ]);
    }
}
