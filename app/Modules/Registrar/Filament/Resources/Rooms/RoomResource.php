<?php

namespace App\Modules\Registrar\Filament\Resources\Rooms;

use App\Modules\Accounts\Support\ChecksPageAccess;
use App\Modules\Registrar\Enums\RoomType;
use App\Modules\Registrar\Models\Room;
use App\Support\Filament\InSidebarSection;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ColumnGroup;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Validation\Rules\Unique;
use UnitEnum;

/** Room inventory: location, type, inspection, use for classes, and capacity. */
class RoomResource extends Resource
{
    use ChecksPageAccess;
    use InSidebarSection;

    protected static ?string $model = Room::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHomeModern;

    protected static string|UnitEnum|null $navigationGroup = 'Enrollment';

    /** Maintenance in the Rooms Monitoring dropdown of the Enrollment menu (SidebarSection; user request 2026-12-11). */
    protected static ?string $navigationParentItem = 'Rooms Monitoring';

    protected static ?string $navigationLabel = 'Maintenance';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'code';

    /** @return array<string, string> buildings already entered, for suggestions and the filter */
    private static function buildings(): array
    {
        return Room::query()->whereNotNull('building')->distinct()->orderBy('building')->pluck('building', 'building')->all();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Location')
                ->columns(['default' => 1, 'md' => 3])
                ->schema([
                    TextInput::make('building')
                        ->required()
                        ->maxLength(100)
                        ->datalist(fn () => array_values(self::buildings()))
                        ->placeholder('Bagobo Building'),
                    TextInput::make('floor')
                        ->maxLength(30)
                        ->datalist(['Basement 1', 'Ground', '1st', '2nd', '3rd', '4th', '5th'])
                        ->placeholder('1st'),
                    TextInput::make('code')
                        ->label('Room #')
                        ->required()
                        ->maxLength(30)
                        ->placeholder('BG 101')
                        ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule, Get $get) => $rule->where('building', $get('building')))
                        ->validationMessages(['unique' => 'This room # already exists in this building.']),
                ]),
            Section::make('Room')
                ->columns(['default' => 1, 'md' => 3])
                ->schema([
                    TextInput::make('name')->label('Description')->maxLength(255)->placeholder('SHS Computer Laboratory')->columnSpan(['md' => 2]),
                    Select::make('type')
                        ->label('Type of room')
                        ->options(RoomType::class)
                        ->default(RoomType::Classroom->value)
                        ->required()
                        ->live()
                        ->afterStateUpdated(function (Set $set, $state) {
                            $type = $state instanceof RoomType ? $state : RoomType::tryFrom((string) $state);
                            if ($type) {
                                $set('for_subject_assignment', $type->usedForClasses());
                                $set('check_conflict', $type->usedForClasses());
                            }
                        }),
                    DatePicker::make('last_inspected_on')->label('Last inspection date')->maxDate(now()),
                    TextInput::make('remarks')->label('Status / remarks')->maxLength(255)->columnSpan(['md' => 2])
                        ->placeholder('e.g. aircon under repair'),
                ]),
            Section::make('Use and capacity')
                ->columns(['default' => 1, 'md' => 3])
                ->schema([
                    Toggle::make('for_subject_assignment')->label('For subject assignment')->default(true)
                        ->helperText('Can be picked as the room of a class schedule.'),
                    Toggle::make('check_conflict')->label('Check room conflict')->default(true)
                        ->helperText('Two classes can\'t use this room at the same time.'),
                    Toggle::make('is_active')->label('Available')->default(true)
                        ->helperText('Turn off while the room can\'t be used.'),
                    TextInput::make('capacity_regular')->label('Capacity: regular students')->numeric()->minValue(0)->maxValue(2000),
                    TextInput::make('capacity_irregular')->label('Capacity: irregular students')->numeric()->minValue(0)->maxValue(2000),
                    TextInput::make('capacity')->label('Capacity: total')->numeric()->minValue(0)->maxValue(5000)
                        ->helperText('Left empty: regular + irregular.')
                        ->rule(fn (Get $get) => function (string $attribute, $value, \Closure $fail) use ($get) {
                            $parts = (int) $get('capacity_regular') + (int) $get('capacity_irregular');
                            if (filled($value) && $parts > (int) $value) {
                                $fail("The total can't be less than regular + irregular ({$parts}).");
                            }
                        }),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort(fn (Builder $query) => $query->orderBy('building')->orderBy('code'))
            ->striped()
            ->paginated([25, 50, 100])
            ->columns([
                ColumnGroup::make('Location', [
                    TextColumn::make('building')->searchable()->sortable()->placeholder('-'),
                    TextColumn::make('floor')->placeholder('-'),
                ]),
                TextColumn::make('code')->label('Room #')->searchable()->sortable()->weight('bold'),
                TextColumn::make('last_inspected_on')->label('Last inspection')->date('M j, Y')->sortable()->placeholder('-'),
                TextColumn::make('name')->label('Description')->searchable()->placeholder('-')->wrap(),
                TextColumn::make('type')->label('Type of room')->badge()->sortable(),
                TextColumn::make('remarks')->label('Status / remarks')->placeholder('-')->wrap()->toggleable(),
                IconColumn::make('for_subject_assignment')->label('For subject assignment')->boolean()->alignCenter(),
                IconColumn::make('check_conflict')->label('Check room conflict')->boolean()->alignCenter(),
                ColumnGroup::make('Capacity (no. of students)', [
                    TextColumn::make('capacity_regular')->label('Reg.')->alignCenter()->placeholder(''),
                    TextColumn::make('capacity_irregular')->label('Irreg.')->alignCenter()->placeholder(''),
                    TextColumn::make('capacity')->label('Total')->alignCenter()->weight('bold')->placeholder(''),
                ])->alignCenter(),
                IconColumn::make('is_active')->label('Available')->boolean()->alignCenter()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('building')->options(fn () => self::buildings()),
                SelectFilter::make('type')->label('Type of room')->options(RoomType::class)->multiple(),
                TernaryFilter::make('for_subject_assignment')->label('For subject assignment'),
                TernaryFilter::make('check_conflict')->label('Check room conflict'),
                TrashedFilter::make(),
            ])
            ->recordActions([EditAction::make()->modalWidth('4xl'), DeleteAction::make(), RestoreAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageRooms::route('/')];
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }
}
