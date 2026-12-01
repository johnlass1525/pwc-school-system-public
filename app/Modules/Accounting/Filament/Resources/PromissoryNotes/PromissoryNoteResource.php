<?php

namespace App\Modules\Accounting\Filament\Resources\PromissoryNotes;

use App\Modules\Accounting\Enums\PromissoryStatus;
use App\Modules\Accounting\Models\PromissoryNote;
use App\Modules\Accounts\Support\ChecksPageAccess;
use App\Modules\Registrar\Models\Term;
use App\Support\Forms\YearSemesterPicker;
use App\Modules\Students\Models\Student;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Promissory notes: allow enrolling for a term without the downpayment. */
class PromissoryNoteResource extends Resource
{
    use ChecksPageAccess;

    protected static ?string $model = PromissoryNote::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentCheck;

    protected static string|UnitEnum|null $navigationGroup = 'Fees & Assessment';

    protected static ?int $navigationSort = 25;

    protected static ?string $navigationLabel = 'Promissory notes';

    protected static ?string $modelLabel = 'promissory note';

    protected static ?string $recordTitleAttribute = 'pn_no';

    /** @return array<int, string> */
    public static function termOptions(): array
    {
        return Term::query()->with('schoolYear')->get()
            ->sortByDesc(fn (Term $t) => [$t->schoolYear->starts_on, $t->id])
            ->mapWithKeys(fn (Term $t) => [$t->id => $t->name.($t->enrollment_open ? ' (enrollment open)' : '')])
            ->all();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(['default' => 1, 'md' => 2])->components([
            Select::make('student_id')->label('Student')->required()->searchable()
                ->getSearchResultsUsing(fn (string $search) => Student::query()
                    ->where(fn ($q) => $q->where('student_no', 'like', "%{$search}%")->orWhere('last_name', 'like', "%{$search}%")->orWhere('first_name', 'like', "%{$search}%"))
                    ->orderBy('last_name')->limit(20)->get()
                    ->mapWithKeys(fn (Student $s) => [$s->id => "{$s->student_no} - {$s->full_name}"]))
                ->getOptionLabelUsing(fn ($value) => ($s = Student::withTrashed()->find($value)) ? "{$s->student_no} - {$s->full_name}" : null)
                ->disabledOn('edit'),
            ...YearSemesterPicker::tap(YearSemesterPicker::make('term_id', YearSemesterPicker::terms()),
                fn (Select $term) => $term->required()
                    ->default(fn () => Term::query()->where('enrollment_open', true)->latest('id')->value('id'))
                    ->disabledOn('edit')),
            TextInput::make('amount')->label('Amount promised (downpayment)')->numeric()->required()->minValue(0.01)->prefix('₱'),
            DatePicker::make('promised_on')->label('To be paid on or before')->required()->minDate(fn (string $operation) => $operation === 'create' ? today() : null),
            TextInput::make('reason')->required()->maxLength(255)->placeholder('Waiting for the scholarship release')->columnSpanFull(),
            TextInput::make('approved_by')->label('Approved by')->required()->maxLength(255),
            Select::make('status')->options(PromissoryStatus::class)->default(PromissoryStatus::Active->value)->required()->visibleOn('edit'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['student', 'term', 'creator']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('pn_no')->label('PN no.')->searchable()->weight('bold'),
                TextColumn::make('student.student_no')->label('Student ID')->searchable(),
                TextColumn::make('student.full_name')->label('Student')
                    ->searchable(query: fn (Builder $query, string $search) => $query->whereHas('student', fn ($q) => $q->where('last_name', 'like', "%{$search}%")->orWhere('first_name', 'like', "%{$search}%"))),
                TextColumn::make('term.name')->label('Term'),
                TextColumn::make('amount')->money('PHP')->alignEnd(),
                TextColumn::make('promised_on')->label('Pay by')->date('M j, Y')->sortable()
                    ->color(fn (PromissoryNote $record) => $record->status === PromissoryStatus::Active && $record->promised_on->isPast() ? 'danger' : null),
                TextColumn::make('reason')->wrap()->description(fn (PromissoryNote $record) => "Approved by {$record->approved_by}"),
                TextColumn::make('status')->badge(),
                TextColumn::make('creator.name')->label('Entered by')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->options(PromissoryStatus::class)->default(PromissoryStatus::Active->value),
                YearSemesterPicker::schoolYearFilter(),
                YearSemesterPicker::semesterFilter(),
            ])
            ->recordActions([
                Action::make('settle')->label('Mark settled')->icon(Heroicon::OutlinedCheck)->color('success')
                    ->visible(fn (PromissoryNote $record) => $record->status === PromissoryStatus::Active && auth()->user()->can('fees.promissory'))
                    ->requiresConfirmation()
                    ->action(fn (PromissoryNote $record) => $record->update(['status' => PromissoryStatus::Settled])),
                EditAction::make(),
            ])
            ->emptyStateHeading('No promissory notes');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManagePromissoryNotes::route('/')];
    }
}
