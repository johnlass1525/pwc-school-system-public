<?php

namespace App\Modules\Registrar\Filament\Pages;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\SchoolYear;
use App\Modules\Registrar\Services\TransfereeInfoService;
use App\Modules\Students\Enums\EntryStatus;
use App\Modules\Students\Models\Student;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * Registrar > Transferee Info Maintenance: the transferees (entry status Transferee) with the school they came from,
 * school year last attended, previous course and whether their honorable dismissal and transcript / Form 137 are in.
 * Edit records the transfer details; changing the school, school year or course needs a reason and is logged as a
 * critical information change. Listed in the sidebar by RegistrarMenu.
 */
class TransfereeInfoMaintenance extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|UnitEnum|null $navigationGroup = 'Registrar';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'Transferee Info Maintenance';

    protected static ?string $slug = 'transferee-info';

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class) && (bool) auth()->user()?->can('registrar.view');
    }

    public static function canEdit(): bool
    {
        return (bool) auth()->user()?->can('registrar.documents');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(Student::query()->with(['program', 'gradeLevel', 'entryTerm.schoolYear', 'transfereeInfo'])
                ->where('entry_status', EntryStatus::Transferee->value))
            ->heading('Transferees')
            ->description('Students whose entry status is Transferee. Set it on Admission > Change critical info.')
            ->defaultSort('last_name')
            ->paginated([15, 30, 50, 100])->defaultPaginationPageOption(30)
            ->emptyStateHeading('No transferees')
            ->columns([
                TextColumn::make('student_no')->label('Student ID')->searchable()->sortable(),
                TextColumn::make('full_name')->label('Name')
                    ->searchable(['last_name', 'first_name', 'middle_name'])->sortable(['last_name', 'first_name']),
                TextColumn::make('program.code')->label('Course / strand')->placeholder('-')
                    ->description(fn (Student $record) => $record->gradeLevel?->name),
                TextColumn::make('last_school')->label('School transferred from')->placeholder('-')->wrap()->searchable()
                    ->description(fn (Student $record) => $record->transfereeInfo?->school_address),
                TextColumn::make('last_school_year')->label('S.Y. last attended')->placeholder('-'),
                TextColumn::make('previous_course')->label('Previous course')->placeholder('-')->wrap()
                    ->description(fn (Student $record) => $record->transfereeInfo?->last_year_level),
                TextColumn::make('transfereeInfo.honorable_dismissal_on')->label('Honorable dismissal')->date('M j, Y')->placeholder('Not yet'),
                TextColumn::make('transfereeInfo.records_received_on')->label('TOR / Form 137')->date('M j, Y')->placeholder('Not yet'),
                TextColumn::make('credentials')->label('Credentials')->badge()
                    ->state(fn (Student $record) => $record->transfereeInfo?->credentialsStatus() ?? 'Lacking: Honorable dismissal, TOR / Form 137')
                    ->color(fn (string $state) => $state === 'Complete' ? 'success' : 'warning'),
            ])
            ->filters([
                SelectFilter::make('department')->options(Department::class)
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null,
                        fn (Builder $q, $value) => $q->whereHas('gradeLevel', fn (Builder $l) => $l->where('department', $value)))),
                SelectFilter::make('program_id')->label('Course / strand')->searchable()
                    ->options(fn () => Program::query()->orderBy('code')->pluck('code', 'id')->all()),
                SelectFilter::make('entry_year')->label('School year admitted')
                    ->options(fn () => SchoolYear::query()->orderByDesc('starts_on')->pluck('name', 'id')->all())
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null,
                        fn (Builder $q, $value) => $q->whereHas('entryTerm', fn (Builder $t) => $t->where('school_year_id', $value)))),
                SelectFilter::make('credentials')->label('Credentials')
                    ->options(['complete' => 'Complete', 'lacking' => 'Lacking'])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        'complete' => $query->whereHas('transfereeInfo', fn (Builder $i) => $i->whereNotNull('honorable_dismissal_on')->whereNotNull('records_received_on')),
                        'lacking' => $query->whereDoesntHave('transfereeInfo', fn (Builder $i) => $i->whereNotNull('honorable_dismissal_on')->whereNotNull('records_received_on')),
                        default => $query,
                    }),
            ])
            ->recordActions([
                Action::make('edit')->label('Edit')->icon(Heroicon::OutlinedPencilSquare)
                    ->visible(fn () => static::canEdit())
                    ->modalHeading(fn (Student $record) => "Transferee info: {$record->student_no} - {$record->full_name}")
                    ->fillForm(fn (Student $record) => [
                        'last_school' => $record->last_school,
                        'last_school_year' => $record->last_school_year,
                        'previous_course' => $record->previous_course,
                        ...($record->transfereeInfo?->only(['school_address', 'last_year_level', 'transfer_reason', 'remarks']) ?? []),
                        'honorable_dismissal_on' => $record->transfereeInfo?->honorable_dismissal_on?->toDateString(),
                        'records_received_on' => $record->transfereeInfo?->records_received_on?->toDateString(),
                    ])
                    ->schema(fn (Student $record) => $this->formFields($record))
                    ->action(function (Student $record, array $data, Action $action) {
                        abort_unless(static::canEdit(), 403);
                        try {
                            app(TransfereeInfoService::class)->save($record, $data, auth()->user());
                        } catch (ValidationException $e) {
                            Notification::make()->danger()->title('Not saved')->body(collect($e->errors())->flatten()->first())->send();
                            $action->halt();
                        }
                        Notification::make()->success()->title('Transferee info saved')->body($record->full_name)->send();
                    }),
            ]);
    }

    /** @return list<Component> */
    private function formFields(Student $record): array
    {
        $changed = fn (Get $get) => collect(TransfereeInfoService::RECORD_FIELDS)
            ->contains(fn (string $field) => trim((string) $get($field)) !== trim((string) $record->getAttribute($field)));

        return [
            Section::make('Previous school')->schema([
                TextInput::make('last_school')->label('School transferred from')->maxLength(255)->live(onBlur: true),
                TextInput::make('school_address')->label('School address')->maxLength(255),
                Grid::make(3)->schema([
                    TextInput::make('last_school_year')->label('S.Y. last attended')->placeholder('2024-2025')->maxLength(9)->live(onBlur: true),
                    TextInput::make('previous_course')->label('Previous course / strand')->maxLength(255)->live(onBlur: true),
                    TextInput::make('last_year_level')->label('Last year level attended')->placeholder('2nd Year')->maxLength(60),
                ]),
                TextInput::make('transfer_reason')->label('Reason for transferring')->maxLength(255),
                TextInput::make('reason')->label('Reason for changing the school record')
                    ->helperText('The school, S.Y. last attended and previous course are part of the school record; the change is logged.')
                    ->required($changed)->visible($changed)->maxLength(255),
            ]),
            Section::make('Transfer credentials')->schema([
                Grid::make(2)->schema([
                    DatePicker::make('honorable_dismissal_on')->label('Honorable dismissal received')->maxDate(now()),
                    DatePicker::make('records_received_on')->label('TOR / Form 137 received')->maxDate(now()),
                ]),
                Textarea::make('remarks')->rows(2)->maxLength(2000),
            ]),
        ];
    }
}
