<?php

namespace App\Modules\Accounting\Filament\Resources\EducationalAssistances;

use App\Modules\Accounting\Enums\AdjustmentType;
use App\Modules\Accounting\Enums\DiscountBasis;
use App\Modules\Accounting\Models\EducationalAssistance;
use App\Modules\Accounts\Support\ChecksPageAccess;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;
use App\Support\Filament\InSidebarSection;

/**
 * Fee adjustment types (old "List of fee adjustment"): the discounts and scholarships chosen on Fee adjustments,
 * each a percent or a fixed amount on tuition / misc / other charges.
 */
class EducationalAssistanceResource extends Resource
{
    use InSidebarSection;
    use ChecksPageAccess;

    protected static ?string $model = EducationalAssistance::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGift;

    protected static string|UnitEnum|null $navigationGroup = 'Fees & Assessment';

    /** In the Fee maintenance dropdown of the Fees & Assessment menu (SidebarSection). */
    protected static ?string $navigationParentItem = 'Fee maintenance';

    protected static ?int $navigationSort = 40;

    protected static ?string $navigationLabel = 'Fee adjustment types';

    protected static ?string $modelLabel = 'fee adjustment type';

    protected static ?string $slug = 'fee-adjustment-types';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components(self::fields());
    }

    /** @return array<int, mixed> also used by "New adjustment type" on Fee adjustments */
    public static function fields(): array
    {
        $fixed = fn (Get $get) => $get('kind') === 'fixed';

        return [
            TextInput::make('name')->required()->maxLength(255)->placeholder('25% Athletes Discount (tuition)')->columnSpanFull(),
            TextInput::make('sub_assistance')->label('Sub-assistance')->maxLength(255)->placeholder('Optional'),
            Select::make('type')->options([
                AdjustmentType::Discount->value => AdjustmentType::Discount->getLabel(),
                AdjustmentType::Scholarship->value => AdjustmentType::Scholarship->getLabel(),
            ])->required()->default(AdjustmentType::Discount->value),
            ToggleButtons::make('kind')->label('Discount')->inline()->live()
                ->options(['percent' => 'Percent', 'fixed' => 'Fixed amount (Php)'])
                ->default('percent')
                ->afterStateHydrated(fn (ToggleButtons $component, ?EducationalAssistance $record) => $component->state($record?->isFixed() ? 'fixed' : 'percent')),
            TextInput::make('percent')->numeric()->minValue(0.0001)->maxValue(100)->suffix('%')
                ->required(fn (Get $get) => ! $fixed($get))->visible(fn (Get $get) => ! $fixed($get)),
            TextInput::make('fixed_amount')->label('Amount')->numeric()->minValue(0.01)->maxValue(9999999999.99)->prefix('Php')
                ->required($fixed)->visible($fixed),
            Select::make('basis')->label('Discount on')->options(DiscountBasis::class)->required()->default(DiscountBasis::Tuition->value),
            Checkbox::make('all_semesters')->label('All semesters')->helperText('Ticked as "ALL SEM?" in the old list.'),
            Toggle::make('is_active')->label('Active')->default(true),
        ];
    }

    /**
     * Keep only the percent or the fixed amount, as chosen.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function clean(array $data): array
    {
        $kind = $data['kind'] ?? 'percent';
        unset($data['kind']);

        return $kind === 'fixed' ? [...$data, 'percent' => null] : [...$data, 'fixed_amount' => null];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->paginated([25, 50, 100, 'all'])
            ->defaultPaginationPageOption(100)
            ->columns([
                TextColumn::make('name')->searchable()->sortable()->weight('bold')
                    ->description(fn (EducationalAssistance $record) => $record->sub_assistance),
                TextColumn::make('discount')->label('Discount')->state(fn (EducationalAssistance $record) => $record->discountLabel())->alignEnd(),
                TextColumn::make('basis')->label('Discount on')->badge()->color('gray'),
                TextColumn::make('type')->badge()->toggleable(),
                IconColumn::make('all_semesters')->label('All sem?')->icon(fn ($state) => $state ? Heroicon::OutlinedCheck : null)->color('success'),
                IconColumn::make('is_active')->label('Active')->boolean()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('basis')->label('Discount on')->options(DiscountBasis::class),
                TrashedFilter::make(),
            ])
            ->recordActions([
                EditAction::make()->mutateDataUsing(fn (array $data) => self::clean($data)),
                DeleteAction::make(),
                RestoreAction::make(),
            ])
            ->emptyStateHeading('No fee adjustment types yet');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageEducationalAssistances::route('/')];
    }
}
