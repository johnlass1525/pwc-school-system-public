<?php

namespace App\Modules\Accounting\Filament\Resources\Fees\Pages;

use App\Modules\Accounting\Enums\FeeCategory;
use App\Modules\Accounting\Filament\Resources\Fees\FeeResource;
use App\Modules\Accounting\Services\FeeMaintenanceService;
use App\Modules\Registrar\Models\SchoolYear;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

class ManageFees extends ManageRecords
{
    protected static string $resource = FeeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('New fee')->modalWidth('4xl'),
            Action::make('copy')
                ->label('Copy fees to another school year')
                ->icon(Heroicon::OutlinedDocumentDuplicate)
                ->color('gray')
                ->visible(fn () => auth()->user()->can('fees.setup'))
                ->schema([
                    Select::make('from_school_year_id')->label('Copy from')->required()
                        ->options(fn () => SchoolYear::query()->orderByDesc('starts_on')->pluck('name', 'id')),
                    Select::make('to_school_year_id')->label('Copy to')->required()
                        ->options(fn () => SchoolYear::query()->orderByDesc('starts_on')->pluck('name', 'id')),
                    TextInput::make('increase_percent')->label('Increase amounts by (%)')->numeric()->default(0)->minValue(-100)->maxValue(100)
                        ->helperText('0 copies the same amounts. Fees already in the target year are skipped.'),
                ])
                ->action(function (array $data) {
                    $copied = app(FeeMaintenanceService::class)->copy(
                        SchoolYear::query()->findOrFail($data['from_school_year_id']),
                        SchoolYear::query()->findOrFail($data['to_school_year_id']),
                        (float) ($data['increase_percent'] ?? 0),
                    );
                    Notification::make()->success()->title('Fees copied')
                        ->body("{$copied['fees']} fees, {$copied['excluded']} excluded subjects, {$copied['schemes']} payment schemes.")->send();
                }),
        ];
    }

    public function getTabs(): array
    {
        return collect(FeeCategory::cases())
            ->mapWithKeys(fn (FeeCategory $c) => [$c->value => Tab::make($c->getLabel())->modifyQueryUsing(fn (Builder $query) => $query->where('category', $c))])
            ->all();
    }
}
