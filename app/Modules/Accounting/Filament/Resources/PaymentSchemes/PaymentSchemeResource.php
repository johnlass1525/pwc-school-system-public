<?php

namespace App\Modules\Accounting\Filament\Resources\PaymentSchemes;

use App\Modules\Accounting\Filament\Resources\Fees\FeeResource;
use App\Modules\Accounting\Models\PaymentScheme;
use App\Modules\Accounts\Support\ChecksPageAccess;
use App\Modules\Registrar\Models\SchoolYear;
use BackedEnum;
use Closure;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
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
use Illuminate\Validation\Rules\Unique;
use UnitEnum;
use App\Support\Filament\InSidebarSection;

/** Cash and installment plans: tuition discount and installment due dates per school year. */
class PaymentSchemeResource extends Resource
{
    use InSidebarSection;
    use ChecksPageAccess;

    protected static ?string $model = PaymentScheme::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static string|UnitEnum|null $navigationGroup = 'Fees & Assessment';

    /** In the Fee maintenance dropdown of the Fees & Assessment menu (SidebarSection). */
    protected static ?string $navigationParentItem = 'Fee maintenance';

    protected static ?int $navigationSort = 30;

    protected static ?string $navigationLabel = 'Payment schemes';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Scheme')
                ->columns(['default' => 1, 'md' => 3])
                ->schema([
                    Select::make('school_year_id')->label('School year')->required()
                        ->options(fn () => SchoolYear::query()->orderByDesc('starts_on')->pluck('name', 'id'))
                        ->default(fn () => FeeResource::currentSchoolYearId()),
                    TextInput::make('name')->required()->maxLength(100)->placeholder('Installment (4 payments)')
                        ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule, Get $get) => $rule->where('school_year_id', $get('school_year_id'))),
                    TextInput::make('tuition_discount_percent')->label('Discount on tuition (%)')
                        ->numeric()->minValue(0)->maxValue(100)->default(0)->suffix('%'),
                    TextInput::make('downpayment')->label('Downpayment upon enrollment')
                        ->helperText('Paid before enrolling (or a promissory note). 0 = none.')
                        ->numeric()->minValue(0)->default(0)->prefix('₱'),
                    Toggle::make('is_active')->label('Active')->default(true),
                ]),
            Repeater::make('installments')
                ->label('Installments after the downpayment')
                ->helperText('The rest of the assessment is split by these shares (they need not total 100: 1 / 1 / 1 = three equal payments). The schedule on the Certification of Registration is recomputed from the actual balance.')
                ->schema([
                    TextInput::make('label')->required()->maxLength(60)->placeholder('Prelim'),
                    DatePicker::make('due_on')->label('Due date'),
                    TextInput::make('percent')->label('Share')->numeric()->required()->minValue(0.01)->maxValue(100),
                ])
                ->columns(3)
                ->minItems(1)
                ->default([['label' => 'Prelim', 'due_on' => null, 'percent' => 1], ['label' => 'Midterm', 'due_on' => null, 'percent' => 1], ['label' => 'Finals', 'due_on' => null, 'percent' => 1]])
                ->reorderable(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('schoolYear'))
            ->columns([
                TextColumn::make('name')->searchable()->weight('bold'),
                TextColumn::make('tuition_discount_percent')->label('Tuition discount')->suffix('%')->numeric(2),
                TextColumn::make('downpayment')->money('PHP'),
                TextColumn::make('installments')->label('Installments (share of the rest)')
                    ->state(function (PaymentScheme $record) {
                        $total = collect($record->installments)->sum(fn ($i) => (float) $i['percent']) ?: 100;

                        return collect($record->installments)->map(fn ($i) => sprintf(
                            '%s %s%%%s', $i['label'], rtrim(rtrim(number_format((float) $i['percent'] / $total * 100, 2), '0'), '.'), ! empty($i['due_on']) ? ' ('.\Illuminate\Support\Carbon::parse($i['due_on'])->format('M j').')' : ''
                        ))->all();
                    })
                    ->listWithLineBreaks(),
                IconColumn::make('is_active')->label('Active')->boolean(),
                TextColumn::make('schoolYear.name')->label('School year'),
            ])
            ->filters([
                SelectFilter::make('school_year_id')->label('School year')
                    ->options(fn () => SchoolYear::query()->orderByDesc('starts_on')->pluck('name', 'id'))
                    ->default(fn () => FeeResource::currentSchoolYearId()),
                TrashedFilter::make(),
            ])
            ->recordActions([EditAction::make()->modalWidth('4xl'), DeleteAction::make(), RestoreAction::make()])
            ->emptyStateHeading('No payment schemes')
            ->emptyStateDescription('Without a scheme the assessment is one full payment.');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManagePaymentSchemes::route('/')];
    }
}
