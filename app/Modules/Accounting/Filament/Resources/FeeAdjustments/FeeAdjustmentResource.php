<?php

namespace App\Modules\Accounting\Filament\Resources\FeeAdjustments;

use App\Modules\Accounting\Enums\AdjustmentType;
use App\Modules\Accounting\Models\FeeAdjustment;
use App\Modules\Accounts\Support\ChecksPageAccess;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Students\Models\Student;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use App\Support\Forms\YearSemesterPicker;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

/** Fee adjustments: discounts, scholarships / educational plans, added charges and refunds on a term account. */
class FeeAdjustmentResource extends Resource
{
    use ChecksPageAccess;

    protected static ?string $model = FeeAdjustment::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static string|UnitEnum|null $navigationGroup = 'Fees & Assessment';

    protected static ?int $navigationSort = 40;

    protected static ?string $navigationLabel = 'Fee adjustments';

    protected static ?string $modelLabel = 'fee adjustment';

    /** The chosen student's enrollments as school year + semester items. */
    private static function enrollmentItems(): \Closure
    {
        return YearSemesterPicker::enrollments(fn (Get $get) => Enrollment::query()->with('term.schoolYear')->where('student_id', $get('student_id') ?? 0)->get());
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(['default' => 1, 'md' => 2])->components([
            Select::make('student_id')
                ->label('Student')
                ->dehydrated(false)
                ->searchable()
                ->live()
                ->required()
                ->afterStateHydrated(fn (Set $set, ?FeeAdjustment $record) => $record ? $set('student_id', $record->enrollment?->student_id) : null)
                ->getSearchResultsUsing(fn (string $search) => Student::query()
                    ->where(fn ($q) => $q->where('student_no', 'like', "%{$search}%")->orWhere('last_name', 'like', "%{$search}%")->orWhere('first_name', 'like', "%{$search}%"))
                    ->whereHas('enrollments')->orderBy('last_name')->limit(20)->get()
                    ->mapWithKeys(fn (Student $s) => [$s->id => "{$s->student_no} - {$s->full_name}"]))
                ->getOptionLabelUsing(fn ($value) => ($s = Student::withTrashed()->find($value)) ? "{$s->student_no} - {$s->full_name}" : null)
                ->afterStateUpdated(function (Set $set, Get $get, $state) {
                    $id = $state ? Enrollment::query()->where('student_id', $state)->latest('id')->value('id') : null;
                    $set('enrollment_id', $id);
                    $set(YearSemesterPicker::yearField('enrollment_id'), YearSemesterPicker::yearOf(self::enrollmentItems()($get), $id));
                })
                ->disabledOn('edit'),
            ...YearSemesterPicker::tap(YearSemesterPicker::make('enrollment_id', self::enrollmentItems()),
                fn (Select $semester) => $semester->required()->disabledOn('edit')),
            Select::make('type')->options(AdjustmentType::class)->required()->default(AdjustmentType::Discount->value),
            TextInput::make('percent')
                ->label('Percent of tuition (optional)')
                ->helperText('E.g. 100 for a full tuition grant. Fills in the amount from the saved assessment.')
                ->numeric()->minValue(0.0001)->maxValue(100)->suffix('%')
                ->live(onBlur: true)
                ->afterStateUpdated(function (Get $get, Set $set, $state) {
                    $tuition = (float) \App\Modules\Accounting\Models\Assessment::query()->where('enrollment_id', $get('enrollment_id'))->value('tuition_total');
                    if ($state !== null && $state !== '' && $tuition > 0) {
                        $set('amount', round($tuition * (float) $state / 100, 2));
                    }
                }),
            TextInput::make('amount')->numeric()->required()->minValue(0.01)->maxValue(9999999999.99)->prefix('₱'),
            TextInput::make('description')->required()->maxLength(255)->placeholder('Sibling discount')->columnSpanFull(),
            TextInput::make('reason')->label('Reason / reference')->maxLength(255)->placeholder('Approved by the President, memo 2026-14'),
            DatePicker::make('adjusted_on')->label('Date')->required()->default(today())->maxDate(today()),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['enrollment.student', 'enrollment.term', 'adjuster']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('adjusted_on')->label('Date')->date('M j, Y')->sortable(),
                TextColumn::make('enrollment.student.student_no')->label('Student ID')->searchable(),
                TextColumn::make('enrollment.student.full_name')->label('Student')
                    ->searchable(query: fn (Builder $query, string $search) => $query->whereHas('enrollment.student', fn ($q) => $q->where('last_name', 'like', "%{$search}%")->orWhere('first_name', 'like', "%{$search}%"))),
                TextColumn::make('enrollment.term.name')->label('Term'),
                TextColumn::make('type')->badge(),
                TextColumn::make('description')->wrap()->description(fn (FeeAdjustment $record) => $record->reason),
                TextColumn::make('amount')->money('PHP')->alignEnd()
                    ->color(fn (FeeAdjustment $record) => $record->type->isCredit() ? 'success' : 'warning')
                    ->prefix(fn (FeeAdjustment $record) => $record->type->isCredit() ? '− ' : '+ '),
                TextColumn::make('adjuster.name')->label('By')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('type')->options(AdjustmentType::class),
                TrashedFilter::make(),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make(), RestoreAction::make()])
            ->emptyStateHeading('No fee adjustments');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageFeeAdjustments::route('/')];
    }
}
