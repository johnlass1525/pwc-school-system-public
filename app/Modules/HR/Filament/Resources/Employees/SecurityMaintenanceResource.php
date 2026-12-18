<?php

namespace App\Modules\HR\Filament\Resources\Employees;

use App\Modules\Accounts\Support\ChecksPageAccess;
use App\Modules\HR\Enums\SecurityMaintenanceType;
use App\Modules\HR\Models\SecurityMaintenancePerson;
use App\Modules\Students\Enums\Sex;
use Closure;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class SecurityMaintenanceResource extends Resource
{
    use ChecksPageAccess;

    public const GROUP = 'Security & Maintenance Management';

    protected static ?string $model = SecurityMaintenancePerson::class;

    protected static ?string $slug = 'security-maintenance-personnel';

    protected static string|\UnitEnum|null $navigationGroup = self::GROUP;

    protected static ?string $navigationLabel = 'Personal Data';

    protected static ?string $pluralModelLabel = 'Personal Data';

    protected static ?string $recordTitleAttribute = 'full_name';

    protected static ?int $navigationSort = 10;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Personal information')->columns(3)->schema([
                TextInput::make('personnel_no')->label('Personnel ID')->required()->trim()->maxLength(20)->unique(ignoreRecord: true),
                Select::make('designation')->options(SecurityMaintenanceType::class)->required(),
                Toggle::make('is_active')->label('Active')->default(true),
                TextInput::make('first_name')->required()->maxLength(100),
                TextInput::make('middle_name')->maxLength(100),
                TextInput::make('last_name')->required()->maxLength(100),
                TextInput::make('suffix')->maxLength(10),
                Select::make('sex')->options(Sex::class)->required(),
                DatePicker::make('birthdate')->maxDate(today()),
                DatePicker::make('date_hired')->required(),
                DatePicker::make('date_separated')->afterOrEqual('date_hired'),
                FileUpload::make('photo_path')->label('Profile photo')->image()->disk('public')
                    ->directory('security-maintenance-photos')->visibility('public')->maxSize(4096)
                    ->preventFilePathTampering(),
            ]),
            Section::make('Contact information')->columns(2)->schema([
                TextInput::make('contact_no')->label('Contact number')->maxLength(30),
                TextInput::make('email')->email()->maxLength(255),
                Textarea::make('address')->maxLength(255)->columnSpanFull(),
                TextInput::make('emergency_contact_name')->maxLength(255),
                TextInput::make('emergency_contact_no')->label('Emergency contact number')->maxLength(30),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('last_name')->columns([
            TextColumn::make('personnel_no')->label('Personnel ID')->searchable()->sortable(),
            TextColumn::make('last_name')->label('Full name')
                ->formatStateUsing(fn (SecurityMaintenancePerson $record): string => $record->full_name)
                ->searchable(['first_name', 'middle_name', 'last_name'])->sortable(['last_name', 'first_name']),
            TextColumn::make('designation')->badge(),
            IconColumn::make('is_active')->label('Active')->boolean(),
        ])->filters([
            SelectFilter::make('designation')->options(SecurityMaintenanceType::class),
            TrashedFilter::make(),
        ])->recordActions([ViewAction::make(), EditAction::make()]);
    }

    public static function personnelPicker(string $field, ?Closure $scope = null): Select
    {
        $query = fn (): Builder => SecurityMaintenancePerson::withTrashed()->when($scope !== null, $scope);
        $label = fn (SecurityMaintenancePerson $person): string => $person->personnel_no.' — '.$person->full_name;

        return Select::make($field)->label('Guard / Maintenance')->searchable()->live()
            ->getSearchResultsUsing(function (string $search) use ($query, $label): array {
                $search = '%'.trim($search).'%';

                return $query()->where(fn (Builder $people): Builder => $people->whereLike('personnel_no', $search)
                    ->orWhereLike('first_name', $search)->orWhereLike('last_name', $search))
                    ->orderBy('last_name')->orderBy('first_name')->limit(25)->get()
                    ->mapWithKeys(fn (SecurityMaintenancePerson $person): array => [$person->id => $label($person)])->all();
            })
            ->getOptionLabelUsing(fn (int|string $value): ?string => ($person = $query()->find($value)) ? $label($person) : null);
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()->withoutGlobalScope(SoftDeletingScope::class);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSecurityMaintenance::route('/'),
            'create' => Pages\CreateSecurityMaintenance::route('/create'),
            'view' => Pages\ViewSecurityMaintenance::route('/{record}'),
            'edit' => Pages\EditSecurityMaintenance::route('/{record}/edit'),
        ];
    }
}
