<?php

namespace App\Modules\HR\Filament\Pages;

use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class EdtrZonePunchHistory extends BiometricPunchHistory
{
    protected static ?string $slug = 'edtr/zone-punch-history';

    protected static ?string $title = 'Zone Punch History';

    protected static bool $shouldRegisterNavigation = false;

    public static function canAccess(): bool
    {
        return EdtrZoning::canAccessScreen('zone-punch-history');
    }

    public function table(Table $table): Table
    {
        return parent::table($table)->modifyQueryUsing(fn (Builder $query): Builder => $query->whereNotNull('edtr_zone_id'));
    }
}
