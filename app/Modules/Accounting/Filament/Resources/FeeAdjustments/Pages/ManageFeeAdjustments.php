<?php

namespace App\Modules\Accounting\Filament\Resources\FeeAdjustments\Pages;

use App\Modules\Accounting\Filament\Resources\EducationalAssistances\EducationalAssistanceResource;
use App\Modules\Accounting\Filament\Resources\FeeAdjustments\FeeAdjustmentResource;
use App\Modules\Accounting\Models\EducationalAssistance;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;

class ManageFeeAdjustments extends ManageRecords
{
    protected static string $resource = FeeAdjustmentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('New adjustment')->modalWidth('4xl')
                ->mutateDataUsing(fn (array $data, CreateAction $action) => [
                    ...FeeAdjustmentResource::prepare($data, null, $action),
                    'adjusted_by' => auth()->id(),
                ]),
            // Create a type of fee adjustment here, without leaving the page (list on Fee maintenance → Fee adjustment types).
            Action::make('newType')
                ->label('New adjustment type')
                ->icon(Heroicon::OutlinedPlus)
                ->color('gray')
                ->visible(fn () => auth()->user()->can('fees.setup'))
                ->modalHeading('New fee adjustment type')
                ->modalWidth('2xl')
                ->schema(EducationalAssistanceResource::fields())
                ->action(function (array $data) {
                    $type = EducationalAssistance::query()->create(EducationalAssistanceResource::clean($data));
                    Notification::make()->success()->title('Fee adjustment type added')->body($type->label())->send();
                }),
            Action::make('types')
                ->label('Adjustment types')
                ->icon(Heroicon::OutlinedListBullet)
                ->color('gray')
                ->link()
                ->visible(fn () => EducationalAssistanceResource::canAccess())
                ->url(fn () => EducationalAssistanceResource::getUrl()),
        ];
    }
}
