<?php

namespace App\Modules\Registrar\Filament\Pages\RoomsMonitoring;

use App\Modules\Registrar\Enums\RoomType;
use App\Modules\Registrar\Filament\Pages\Reports\EnrollmentReport;
use App\Modules\Registrar\Models\Room;
use App\Modules\Registrar\Models\Term;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Rooms Monitoring > Room Listings: every room with its building and floor, type, capacity, whether it takes classes,
 * and how many classes it holds this semester; filter by building, type and status. Print gives the list.
 */
class RoomListings extends EnrollmentReport
{
    protected static ?string $navigationParentItem = 'Rooms Monitoring';

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Room Listings';

    protected static ?string $title = 'Room listings';

    protected static ?string $slug = 'rooms-monitoring/listings';

    public function table(Table $table): Table
    {
        $termId = Term::current()?->id;

        return $table
            ->query(fn () => Room::query()->withCount(['classSchedules as classes_count' => fn (Builder $q) => $q->where('term_id', $termId)]))
            ->defaultSort(fn (Builder $query) => $query->orderBy('building')->orderBy('code'))
            ->groups([Group::make('building')->label('Building')])
            ->defaultGroup('building')
            ->columns([
                TextColumn::make('code')->label('Room')->weight('bold')->searchable()->sortable(),
                TextColumn::make('name')->label('Name')->searchable()->placeholder('-'),
                TextColumn::make('floor')->label('Floor')->placeholder('-'),
                TextColumn::make('type')->label('Type')->badge()->placeholder('-'),
                TextColumn::make('capacity')->label('Capacity')->numeric()->placeholder('-')->sortable(),
                IconColumn::make('for_subject_assignment')->label('For classes')->boolean(),
                TextColumn::make('classes_count')->label('Classes this semester')->numeric()->sortable(),
                IconColumn::make('is_active')->label('Active')->boolean(),
                TextColumn::make('remarks')->label('Status / remarks')->placeholder('-')->wrap()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('building')
                    ->options(fn () => Room::query()->whereNotNull('building')->distinct()->orderBy('building')->pluck('building', 'building')->all()),
                SelectFilter::make('type')->options(RoomType::class),
                TernaryFilter::make('is_active')->label('Active'),
                TernaryFilter::make('for_subject_assignment')->label('For classes'),
            ]);
    }
}
