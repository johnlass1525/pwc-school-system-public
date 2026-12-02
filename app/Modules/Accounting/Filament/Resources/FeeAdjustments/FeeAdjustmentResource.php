<?php

namespace App\Modules\Accounting\Filament\Resources\FeeAdjustments;

use App\Modules\Accounting\Enums\AdjustmentType;
use App\Modules\Accounting\Enums\DiscountBasis;
use App\Modules\Accounting\Models\EducationalAssistance;
use App\Modules\Accounting\Models\FeeAdjustment;
use App\Modules\Accounting\Services\FeeAdjustmentService;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\View;
use App\Modules\Accounts\Support\ChecksPageAccess;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Students\Models\Student;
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

    protected static string|UnitEnum|null $navigationGroup = 'Fees & Assessment';

    protected static ?string $navigationParentItem = \App\Modules\Accounting\Filament\PaymentMenu::LABEL;

    protected static ?int $navigationSort = \App\Modules\Accounting\Filament\PaymentMenu::SORT['fee_adjustments'];

    protected static ?string $navigationLabel = 'Fee Adjustments';

    protected static ?string $modelLabel = 'fee adjustment';

    /** The chosen student's enrollments as school year + semester items. */
    private static function enrollmentItems(): \Closure
    {
        return YearSemesterPicker::enrollments(fn (Get $get) => Enrollment::query()->with('term.schoolYear')->where('student_id', $get('student_id') ?? 0)->get());
    }

    /**
     * Fill the amount from the percent (and the rest from the educational assistance) before saving; a problem is
     * shown as a notification and keeps the modal open.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function prepare(array $data, ?FeeAdjustment $record, \Filament\Actions\Action $action): array
    {
        try {
            return app(FeeAdjustmentService::class)->prepare($data, $record);
        } catch (\Illuminate\Validation\ValidationException $e) {
            \Filament\Notifications\Notification::make()->danger()->title('Not saved')->body(collect($e->errors())->flatten()->first())->send();
            $action->halt();
        }

        return $data;
    }

    private static function enrollment(Get $get): ?Enrollment
    {
        $id = $get('enrollment_id');

        return $id ? Enrollment::query()->with(['student', 'program', 'curriculum', 'gradeLevel', 'term'])->find($id) : null;
    }

    private static function chosenType(Get $get): ?EducationalAssistance
    {
        $id = $get('educational_assistance_id');

        return $id ? EducationalAssistance::withTrashed()->find($id) : null;
    }

    private static function isCredit(Get $get): bool
    {
        $type = $get('type');

        return ($type instanceof AdjustmentType ? $type : AdjustmentType::tryFrom((string) $type))?->isCredit() ?? true;
    }

    /** @return array<string, mixed> */
    private static function summaryData(Get $get, ?FeeAdjustment $record): array
    {
        $e = self::enrollment($get);
        if (! $e) {
            return ['summary' => null, 'existing' => collect(), 'new' => 0.0];
        }
        $service = app(FeeAdjustmentService::class);
        $basis = DiscountBasis::tryFrom((string) ($get('basis') instanceof DiscountBasis ? $get('basis')->value : $get('basis'))) ?? DiscountBasis::Tuition;
        $type = self::chosenType($get);
        $new = match (true) {
            ! self::isCredit($get) => 0.0,
            $type?->isFixed() => round(min((float) $type->fixed_amount, $service->base($e, $type->basis)), 2),
            (float) $get('percent') > 0 => $service->amountFor($e, (float) $get('percent'), $basis),
            default => 0.0,
        };

        return [
            'summary' => $service->summary($e, $new, $record?->id),
            'existing' => $service->discounts($e, $record?->id),
            'new' => $new,
        ];
    }

    /** Listed under Fees & Assessment > Payment. */
    public static function getNavigationItems(): array
    {
        return [\App\Modules\Accounting\Filament\PaymentMenu::parent(), ...parent::getNavigationItems()];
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
                fn (Select $semester) => $semester->required()->live()->disabledOn('edit')),
            Text::make(fn (Get $get) => ($e = self::enrollment($get))
                    ? 'Student: '.mb_strtoupper($e->student->full_name).' · Course / major: '.($e->program ? "{$e->program->code} - {$e->program->name}" : '-')
                        .($e->curriculum?->major ? " / {$e->curriculum->major}" : '').' · Year: '.$e->gradeLevel->name
                    : '')
                ->visible(fn (Get $get) => self::enrollment($get) !== null)
                ->columnSpanFull(),
            ToggleButtons::make('type')->options(AdjustmentType::class)->inline()->required()->live()->default(AdjustmentType::Discount->value)->columnSpanFull(),
            Select::make('educational_assistance_id')
                ->label('Fee adjustment type')
                ->placeholder('Select (or enter the percent below)')
                ->options(fn () => EducationalAssistance::query()->where('is_active', true)->orderBy('name')->orderBy('sub_assistance')->get()
                    ->mapWithKeys(fn (EducationalAssistance $a) => [$a->id => $a->label()])->all())
                ->searchable()
                ->live()
                ->afterStateUpdated(function (Set $set, $state) {
                    if ($a = $state ? EducationalAssistance::query()->find($state) : null) {
                        $set('type', $a->type->value);
                        $set('percent', $a->isFixed() ? null : (float) $a->percent);
                        $set('basis', $a->basis->value);
                        $set('description', trim($a->name.($a->sub_assistance ? " - {$a->sub_assistance}" : '')));
                    }
                })
                ->visible(fn (Get $get) => self::isCredit($get))
                ->helperText(fn (Get $get) => ($t = self::chosenType($get)) && $t->isFixed()
                    ? 'Fixed amount: '.$t->discountLabel().' on the '.mb_strtolower($t->basis->getLabel()).'.'
                    : 'Set up the list with "New adjustment type" or on Fee maintenance → Fee adjustment types.')
                ->columnSpanFull(),
            TextInput::make('percent')
                ->label('Percent')
                ->numeric()->minValue(0.0001)->maxValue(100)->suffix('%')
                ->required(fn (Get $get) => self::isCredit($get) && ! self::chosenType($get)?->isFixed())
                ->disabled(fn (Get $get) => filled($get('educational_assistance_id')))
                ->dehydrated()
                ->live(onBlur: true)
                ->visible(fn (Get $get) => self::isCredit($get) && ! self::chosenType($get)?->isFixed()),
            Select::make('basis')
                ->label('Discount on')
                ->options(DiscountBasis::class)
                ->default(DiscountBasis::Tuition->value)
                ->required(fn (Get $get) => self::isCredit($get))
                ->disabled(fn (Get $get) => filled($get('educational_assistance_id')))
                ->dehydrated()
                ->live()
                ->visible(fn (Get $get) => self::isCredit($get)),
            TextInput::make('amount')->numeric()->minValue(0.01)->maxValue(9999999999.99)->prefix('₱')
                ->required(fn (Get $get) => ! self::isCredit($get))
                ->visible(fn (Get $get) => ! self::isCredit($get))
                ->helperText('Added charges and refunds are entered as an amount.'),
            View::make('accounting::adjustment-summary')
                ->viewData(fn (Get $get, ?FeeAdjustment $record) => self::summaryData($get, $record))
                ->columnSpanFull(),
            TextInput::make('description')->maxLength(255)->placeholder('Filled from the educational assistance')->columnSpanFull()
                ->required(fn (Get $get) => ! self::isCredit($get)),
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
                TextColumn::make('percent')->label('Percent')
                    ->state(fn (FeeAdjustment $record) => $record->percent !== null
                        ? rtrim(rtrim(number_format((float) $record->percent, 4), '0'), '.').'% of '.mb_strtolower(($record->basis ?? DiscountBasis::Tuition)->getLabel())
                        : null)
                    ->placeholder('-'),
                TextColumn::make('amount')->money('PHP')->alignEnd()
                    ->color(fn (FeeAdjustment $record) => $record->type->isCredit() ? 'success' : 'warning')
                    ->prefix(fn (FeeAdjustment $record) => $record->type->isCredit() ? '− ' : '+ '),
                TextColumn::make('adjuster.name')->label('By')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('type')->options(AdjustmentType::class),
                TrashedFilter::make(),
            ])
            ->recordActions([
                EditAction::make()->modalWidth('4xl')
                    ->mutateDataUsing(fn (array $data, FeeAdjustment $record, EditAction $action) => self::prepare([...$data, 'enrollment_id' => $record->enrollment_id], $record, $action)),
                DeleteAction::make(),
                RestoreAction::make(),
            ])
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
