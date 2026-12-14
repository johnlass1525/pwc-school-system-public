<?php

namespace App\Modules\Accounting\Filament\Pages\Receivables;

use App\Modules\Accounting\Enums\AdjustmentType;
use App\Modules\Accounting\Filament\Pages\StudentLedger;
use App\Modules\Accounting\Models\FeeAdjustment;
use App\Modules\Accounting\Services\OldBalanceService;
use App\Modules\Accounting\Services\ReceivablesService;
use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\GradeLevel;
use App\Support\Filament\InSidebarSection;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/**
 * Fees & Assessment > Receivables > Old Balances: what students still owed in the old system, imported once from
 * Excel / CSV (checked and previewed first) or entered one at a time, and the list of old balances with what is
 * left of each. Viewing needs fees.view; importing, adding and removing need fees.adjust.
 */
class OldBalances extends Page implements HasTable
{
    use InSidebarSection;
    use InteractsWithTable;

    protected static string|UnitEnum|null $navigationGroup = 'Fees & Assessment';

    protected static ?string $navigationParentItem = 'Receivables';

    protected static ?int $navigationSort = 50;

    protected static ?string $navigationLabel = 'Old Balances';

    protected static ?string $title = 'Old Balances';

    protected static ?string $slug = 'receivables/old-balances';

    /** @var list<array<string, mixed>> checked rows of the uploaded file, waiting to be imported */
    public array $preview = [];

    public ?string $previewFile = null;

    public ?string $previewAsOf = null;

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class) && (bool) auth()->user()?->can('fees.view');
    }

    public static function canChange(): bool
    {
        return (bool) auth()->user()?->can('fees.adjust');
    }

    public function getSubheading(): ?string
    {
        return 'Balances students still owe from the old system, carried over once. Each goes on the student\'s ledger as an old-record term (the school year / semester it is from), shows in receivables and statements as old accounts, and is paid first by a payment on account.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('import')
                ->label('Import from Excel')
                ->icon(Heroicon::OutlinedArrowUpTray)
                ->visible(fn () => self::canChange())
                ->modalDescription('Excel (.xlsx, .xls) or CSV with a header row: Student No, School Year (2024-2025), Semester (1st, 2nd, Summer; blank for a full school year), Year Level (optional; else the student\'s), Amount, Description (optional). Rows are checked and shown before anything is saved.')
                ->schema([
                    FileUpload::make('file')->required()->disk('local')->directory('old-balance-imports')->preserveFilenames(false)
                        ->acceptedFileTypes(['text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])
                        ->maxSize(10240),
                    DatePicker::make('as_of')->label('Balances as of (cut-off date)')->required()->default(OldBalanceService::defaultAsOf())
                        ->helperText('The date the books record them on (Accounts Receivable against Retained Earnings). Usually the day before this system\'s first school year.'),
                ])
                ->action(function (array $data, Action $action) {
                    try {
                        $rows = app(OldBalanceService::class)->read(Storage::disk('local')->path($data['file']));
                    } catch (ValidationException $e) {
                        Notification::make()->danger()->title('The file can\'t be imported')->body(collect($e->errors())->flatten()->first())->persistent()->send();
                        $action->halt();
                    } finally {
                        Storage::disk('local')->delete($data['file']);
                    }
                    $this->preview = app(OldBalanceService::class)->check($rows);
                    $this->previewFile = basename((string) $data['file']);
                    $this->previewAsOf = $data['as_of'];
                }),
            Action::make('add')
                ->label('Add old balance')
                ->icon(Heroicon::OutlinedPlus)
                ->color('gray')
                ->visible(fn () => self::canChange())
                ->schema([
                    Select::make('student_id')->label('Student')->required()->searchable()
                        ->getSearchResultsUsing(fn (?string $search) => ReceivablesService::studentOptions($search))
                        ->getOptionLabelUsing(fn ($value) => ReceivablesService::studentOptions(null, (int) $value)[$value] ?? null),
                    Grid::make(3)->schema([
                        TextInput::make('school_year')->label('School year')->required()->placeholder('2024-2025'),
                        Select::make('semester')->label('Semester')->placeholder('Full school year')
                            ->options(collect([TermType::FirstSemester, TermType::SecondSemester, TermType::Summer])->mapWithKeys(fn (TermType $t) => [$t->value => $t->getLabel()])->all()),
                        Select::make('grade_level_id')->label('Year level')->placeholder('The student\'s')
                            ->options(fn () => GradeLevel::query()->orderBy('sort_order')->pluck('name', 'id')->all()),
                    ]),
                    Grid::make(2)->schema([
                        TextInput::make('amount')->label('Balance')->required()->numeric()->minValue(0.01)->prefix('₱'),
                        DatePicker::make('as_of')->label('As of')->required()->default(OldBalanceService::defaultAsOf()),
                    ]),
                    TextInput::make('description')->placeholder('Old balance S.Y. 2024-2025')->maxLength(255),
                ])
                ->action(function (array $data, Action $action) {
                    $data['semester'] = match ($data['semester'] ?? null) {
                        TermType::FirstSemester->value => '1st', TermType::SecondSemester->value => '2nd', TermType::Summer->value => 'summer', default => '',
                    };
                    try {
                        $balance = app(OldBalanceService::class)->add($data, auth()->user());
                    } catch (ValidationException $e) {
                        Notification::make()->danger()->title('Not saved')->body(collect($e->errors())->flatten()->first())->send();
                        $action->halt();
                    }
                    Notification::make()->success()->title('Old balance of ₱'.number_format((float) $balance->amount, 2).' added')->send();
                }),
            Action::make('template')
                ->label('Download template')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->visible(fn () => self::canChange())
                ->action(fn (): StreamedResponse => response()->streamDownload(function () {
                    echo "Student No,School Year,Semester,Year Level,Amount,Description\r\n";
                    echo "2024-0001,2024-2025,2nd,,12500.00,Tuition balance\r\n";
                    echo "2023-0105,2023-2024,,,3000.00,\r\n";
                }, 'old-balances-template.csv', ['Content-Type' => 'text/csv'])),
        ];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Check the file before importing')
                ->visible(fn () => $this->preview !== [])
                ->schema([
                    View::make('accounting::old-balances.preview')->viewData(fn () => [
                        'rows' => collect($this->preview),
                        'asOf' => $this->previewAsOf,
                    ]),
                    Actions::make([
                        Action::make('confirmImport')
                            ->label(fn () => 'Import '.collect($this->preview)->whereNull('error')->count().' old balances')
                            ->icon(Heroicon::OutlinedCheck)
                            ->visible(fn () => self::canChange() && collect($this->preview)->whereNull('error')->isNotEmpty())
                            ->requiresConfirmation()
                            ->modalDescription(fn () => 'Adds ₱'.number_format((float) collect($this->preview)->whereNull('error')->sum('amount'), 2).' to the students\' ledgers and receivables, as of '.$this->previewAsOf.'. Rows with an error are skipped.')
                            ->action(fn () => $this->importPreview()),
                        Action::make('discard')->label('Discard')->color('gray')
                            ->action(fn () => $this->reset('preview', 'previewFile', 'previewAsOf')),
                    ]),
                ]),
            View::make('accounting::old-balances.totals')->viewData(fn () => ['totals' => $this->totals()]),
            EmbeddedTable::make(),
        ]);
    }

    public function importPreview(): void
    {
        abort_unless(self::canChange(), 403);
        $rows = collect($this->preview)->map(fn (array $r) => [
            'line' => $r['line'], 'student_no' => $r['student_no'], 'school_year' => $r['school_year'], 'semester' => $r['semester'],
            'grade_level' => $r['grade_level'], 'amount' => (string) $r['amount'], 'description' => $r['description'],
        ])->all();
        try {
            $result = app(OldBalanceService::class)->import($rows, (string) $this->previewAsOf, auth()->user());
        } catch (ValidationException $e) {
            Notification::make()->danger()->title('Nothing imported')->body(collect($e->errors())->flatten()->first())->send();

            return;
        }
        $this->reset('preview', 'previewFile', 'previewAsOf');
        Notification::make()->success()
            ->title("{$result['imported']} old balances imported (₱".number_format($result['amount'], 2).')')
            ->body($result['skipped'] ? "{$result['skipped']} rows with errors were skipped." : null)
            ->send();
    }

    /** @var Collection<int, array{balance: FeeAdjustment, paid: float, remaining: float}>|null keyed by adjustment id, per request */
    private ?Collection $summary = null;

    /** @return Collection<int, array{balance: FeeAdjustment, paid: float, remaining: float}> */
    private function summary(): Collection
    {
        return $this->summary ??= app(OldBalanceService::class)->summary()->keyBy(fn (array $r) => $r['balance']->id);
    }

    /** @return array{count: int, amount: float, paid: float, remaining: float} */
    public function totals(): array
    {
        $all = $this->summary();

        return [
            'count' => $all->count(),
            'amount' => round((float) $all->sum(fn ($r) => (float) $r['balance']->amount), 2),
            'paid' => round((float) $all->sum('paid'), 2),
            'remaining' => round((float) $all->sum('remaining'), 2),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Old balances')
            ->query(fn () => FeeAdjustment::query()->with(['enrollment.student', 'enrollment.term.schoolYear', 'enrollment.gradeLevel', 'adjuster'])
                ->where('type', AdjustmentType::OldBalance->value))
            ->defaultSort('id', 'desc')
            ->searchable()
            ->paginated([25, 50, 100])
            ->columns([
                TextColumn::make('enrollment.student.student_no')->label('Student no.')
                    ->searchable(query: fn (Builder $query, string $search) => $query->whereHas('enrollment.student', fn ($q) => $q->where('student_no', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%")->orWhere('first_name', 'like', "%{$search}%"))),
                TextColumn::make('enrollment.student.full_name')->label('Student')
                    ->url(fn (FeeAdjustment $r) => StudentLedger::getUrl(['student' => $r->enrollment?->student_id])),
                TextColumn::make('term')->label('From')->state(fn (FeeAdjustment $r) => $r->enrollment?->term?->name),
                TextColumn::make('enrollment.gradeLevel.name')->label('Year level'),
                TextColumn::make('description')->wrap(),
                TextColumn::make('amount')->label('Old balance')->money('PHP')->alignEnd(),
                TextColumn::make('remaining')->label('Still owed')->alignEnd()
                    ->state(fn (FeeAdjustment $r) => $this->summary()->get($r->id)['remaining'] ?? 0)
                    ->money('PHP')
                    ->color(fn ($state) => $state > 0 ? 'danger' : 'success'),
                TextColumn::make('adjusted_on')->label('As of')->date('M j, Y'),
                TextColumn::make('adjuster.name')->label('By')->placeholder('-')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('school_year')->label('School year')
                    ->options(fn () => FeeAdjustment::query()->where('type', AdjustmentType::OldBalance->value)->with('enrollment.term.schoolYear')->get()
                        ->mapWithKeys(fn (FeeAdjustment $a) => [$a->enrollment?->term?->school_year_id => $a->enrollment?->term?->schoolYear?->name])->filter()->sort()->all())
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($q, $year) => $q->whereHas('enrollment.term', fn ($t) => $t->where('school_year_id', $year)))),
            ])
            ->recordActions([
                Action::make('remove')
                    ->label('Remove')
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->visible(fn () => self::canChange())
                    ->requiresConfirmation()
                    ->modalDescription('Takes the old balance off the student\'s ledger and reverses its books entry. Refused once an OR has paid part of it.')
                    ->action(function (FeeAdjustment $record, Action $action) {
                        try {
                            app(OldBalanceService::class)->remove($record);
                        } catch (ValidationException $e) {
                            Notification::make()->danger()->title('Not removed')->body(collect($e->errors())->flatten()->first())->send();
                            $action->halt();
                        }
                        Notification::make()->success()->title('Old balance removed')->send();
                    }),
            ])
            ->emptyStateHeading('No old balances yet')
            ->emptyStateDescription('Import them from Excel, or add them one at a time.');
    }
}
