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

    /** College and Basic Education (Senior High strands) curricula apart. */
    public function getTabs(): array
    {
        $department = fn (array $departments) => fn (Builder $query) => $query->whereHas('program', fn (Builder $p) => $p->whereIn('department', $departments));

        return [
            'college' => Tab::make('College')->modifyQueryUsing($department([Department::College])),
            'bed' => Tab::make('Basic Education')->modifyQueryUsing($department([Department::SeniorHigh])),
        ];
    }

    protected function getHeaderActions(): array
    {
        // New curriculum for the tab shown (College or Basic Education).
        return [CreateAction::make()->label('New curriculum')
            ->url(fn () => CurriculumResource::getUrl('create', ['level' => $this->activeTab ?: 'college']))];
    }
}
