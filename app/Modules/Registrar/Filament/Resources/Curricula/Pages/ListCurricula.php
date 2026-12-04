<?php

namespace App\Modules\Registrar\Filament\Resources\Curricula\Pages;

use App\Modules\Registrar\Filament\Resources\Curricula\CurriculumResource;
use App\Modules\Registrar\Enums\Department;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListCurricula extends ListRecords
{
    protected static string $resource = CurriculumResource::class;

    /** College and Basic Education (Pre-Nursery to Grade 12) curricula apart. */
    public function getTabs(): array
    {
        return [
            'college' => Tab::make('College')->modifyQueryUsing(fn (Builder $query) => $query->where('department', Department::College)),
            'bed' => Tab::make('Basic Education')->modifyQueryUsing(fn (Builder $query) => $query->where('department', '!=', Department::College)),
        ];
    }

    protected function getHeaderActions(): array
    {
        // New curriculum for the tab shown (College or Basic Education).
        return [CreateAction::make()->label('New curriculum')
            ->url(fn () => CurriculumResource::getUrl('create', ['level' => $this->activeTab ?: 'college']))];
    }
}
