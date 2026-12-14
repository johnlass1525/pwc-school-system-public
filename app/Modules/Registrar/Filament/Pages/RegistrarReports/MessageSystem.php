<?php

namespace App\Modules\Registrar\Filament\Pages\RegistrarReports;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\HR\Models\Employee;
use App\Modules\Registrar\Models\RegistrarMessage;
use App\Modules\Students\Models\Student;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * Registrar > Reports > Message System, like the old system's MESSAGE SYSTEM: a message for one student or employee
 * (User ID), effective from a date to an optional end date, shown on the pages it targets (On Logon = student portal,
 * Residency Status, Course Evaluation, ...). The list shows ID number (name), college, message, effective dates and
 * targets with Edit and Delete; it is filtered by ID starting with, and shows valid messages only unless invalid
 * (past their end date) ones are included; invalid ones can be deleted at once. Changes need registrar.documents.
 */
class MessageSystem extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|UnitEnum|null $navigationGroup = 'Registrar';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'Message System';

    protected static ?string $slug = 'registrar-reports/messages';

    protected string $view = 'registrar::message-system';

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class) && (bool) auth()->user()?->can('registrar.view');
    }

    public static function canChange(): bool
    {
        return (bool) auth()->user()?->can('registrar.documents');
    }

    public function mount(): void
    {
        $this->form->fill(['user_type' => 'student', 'starts_on' => today()->toDateString(), 'targets' => []]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->disabled(! static::canChange())->components([
            Section::make()->schema([
                ...self::fields(),
                Actions::make([
                    Action::make('add')->label('Add entry')->icon(Heroicon::OutlinedPlus)
                        ->visible(fn () => static::canChange())
                        ->action('add'),
                ]),
            ]),
        ]);
    }

    /** @return list<Component> */
    private static function fields(): array
    {
        return [
            Grid::make(['default' => 1, 'md' => 2])->schema([
                Select::make('user_no')->label('User ID')->required()->searchable()
                    ->placeholder(fn (Get $get) => $get('user_type') === 'employee' ? 'Search an employee by ID or name' : 'Search a student by ID or name')
                    ->getSearchResultsUsing(fn (string $search, Get $get) => self::people((string) $get('user_type'), $search))
                    ->getOptionLabelUsing(fn ($value, Get $get) => self::people((string) $get('user_type'), null, (string) $value)[$value] ?? $value),
                Radio::make('user_type')->hiddenLabel()->inline()->required()->default('student')->live()
                    ->options(['employee' => 'Search Employee', 'student' => 'Student'])
                    ->afterStateUpdated(fn (Set $set) => $set('user_no', null)),
                DatePicker::make('starts_on')->label('Effective Date')->required(),
                DatePicker::make('ends_on')->label('to')->afterOrEqual('starts_on'),
            ]),
            Textarea::make('body')->label('Message')->required()->rows(3)->maxLength(2000),
            Checkbox::make('all_targets')->label('All Target')->live()->dehydrated(false)
                ->afterStateUpdated(fn ($state, Set $set) => $set('targets', $state ? array_keys(RegistrarMessage::TARGETS) : [])),
            CheckboxList::make('targets')->label('Target')->required()->columns(['default' => 1, 'md' => 3])->live()
                ->options(RegistrarMessage::TARGETS)
                ->afterStateUpdated(fn ($state, Set $set) => $set('all_targets', count($state ?? []) === count(RegistrarMessage::TARGETS))),
        ];
    }

    /**
     * Students or employees whose ID or name matches the search (or the one with that ID), as ID => "ID - Name".
     *
     * @return array<string, string>
     */
    private static function people(string $type, ?string $search, ?string $number = null): array
    {
        $employee = $type === 'employee';
        $column = $employee ? 'employee_no' : 'student_no';

        return ($employee ? Employee::query() : Student::query())
            ->when($number !== null, fn (Builder $q) => $q->where($column, $number))
            ->when($number === null, fn (Builder $q) => $q->where(fn (Builder $q) => $q->where($column, 'like', "%{$search}%")
                ->orWhere('last_name', 'like', "%{$search}%")->orWhere('first_name', 'like', "%{$search}%")))
            ->orderBy('last_name')->orderBy('first_name')->limit(30)->get()
            ->mapWithKeys(fn ($person) => [(string) $person->{$column} => "{$person->{$column}} - {$person->last_name}, {$person->first_name}"])
            ->all();
    }

    public function add(): void
    {
        abort_unless(static::canChange(), 403);
        $data = $this->form->getState();
        RegistrarMessage::query()->create([...$this->recipient($data), ...$this->message($data), 'is_active' => true, 'posted_by' => auth()->id()]);

        $this->form->fill(['user_type' => $data['user_type'], 'starts_on' => today()->toDateString(), 'targets' => []]);
        $this->resetTable();
        Notification::make()->success()->title('Message added')->send();
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(RegistrarMessage::query()->with(['student.program', 'student.gradeLevel', 'employee.department', 'program', 'gradeLevel']))
            ->heading('MESSAGES')
            ->defaultSort('created_at', 'desc')
            ->paginated([25, 50, 75, 100])->defaultPaginationPageOption(100)
            ->emptyStateHeading('No messages')
            ->columns([
                TextColumn::make('recipient')->label('ID Number (Name)')->wrap()
                    ->state(fn (RegistrarMessage $record) => self::recipientLabel($record)),
                TextColumn::make('college')->label('College')->wrap()->placeholder('')
                    ->state(fn (RegistrarMessage $record) => self::college($record)),
                TextColumn::make('body')->label('Message')->wrap()->searchable()
                    ->state(fn (RegistrarMessage $record) => $record->text()),
                TextColumn::make('starts_on')->label('Effective Date')
                    ->state(fn (RegistrarMessage $record) => ($record->starts_on?->format('n/j/Y') ?? '-').' to '.($record->ends_on?->format('n/j/Y') ?? '-'))
                    ->color(fn (RegistrarMessage $record) => $record->isExpired() ? 'danger' : null),
                TextColumn::make('targets')->label('Target')->listWithLineBreaks()
                    ->state(fn (RegistrarMessage $record) => $record->targets ? $record->targetLabels() : ['All pages']),
            ])
            ->filtersLayout(FiltersLayout::AboveContent)
            ->filters([
                Filter::make('id_starts_with')
                    ->schema([TextInput::make('value')->label('ID Starts With')])
                    ->query(fn (Builder $query, array $data) => $query->when(filled($data['value'] ?? null), fn (Builder $q) => $q->where(fn (Builder $q) => $q
                        ->whereHas('student', fn (Builder $q) => $q->where('student_no', 'like', $data['value'].'%'))
                        ->orWhereHas('employee', fn (Builder $q) => $q->where('employee_no', 'like', $data['value'].'%'))))),
                Filter::make('validity')
                    ->schema([
                        Grid::make(2)->schema([
                            Checkbox::make('include_invalid')->label('Include Invalid Msg'),
                            Checkbox::make('only_invalid')->label('Show only invalid Msg'),
                        ]),
                    ])
                    ->query(fn (Builder $query, array $data) => match (true) {
                        (bool) ($data['only_invalid'] ?? false) => $query->expired(),
                        (bool) ($data['include_invalid'] ?? false) => $query,
                        default => $query->where(fn (Builder $q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', now()->toDateString())),
                    }),
            ])
            ->headerActions([
                Action::make('deleteInvalid')->label('Delete all invalid Msg')->icon(Heroicon::OutlinedTrash)->color('danger')
                    ->visible(fn () => static::canChange())
                    ->requiresConfirmation()
                    ->modalDescription(fn () => RegistrarMessage::query()->expired()->count().' message(s) past their end date will be deleted.')
                    ->action(function () {
                        $count = 0;
                        RegistrarMessage::query()->expired()->each(function (RegistrarMessage $message) use (&$count) {
                            $message->delete();
                            $count++;
                        });
                        Notification::make()->success()->title("{$count} invalid message(s) deleted")->send();
                    }),
            ])
            ->recordActions([
                EditAction::make()->label('Edit')->schema(self::fields())
                    ->visible(fn () => static::canChange())
                    ->fillForm(fn (RegistrarMessage $record) => [
                        'user_no' => $record->student?->student_no ?? $record->employee?->employee_no,
                        'user_type' => $record->employee_id ? 'employee' : 'student',
                        'starts_on' => $record->starts_on?->toDateString(),
                        'ends_on' => $record->ends_on?->toDateString(),
                        'body' => $record->body,
                        'targets' => $record->targets ?? [],
                        'all_targets' => count($record->targets ?? []) === count(RegistrarMessage::TARGETS),
                    ])
                    ->using(function (RegistrarMessage $record, array $data) {
                        $record->update([...$this->recipient($data), ...$this->message($data)]);

                        return $record;
                    }),
                DeleteAction::make()->label('Delete')->visible(fn () => static::canChange()),
            ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{student_id: ?int, employee_id: ?int}
     */
    private function recipient(array $data): array
    {
        $number = trim((string) ($data['user_no'] ?? ''));
        if (($data['user_type'] ?? 'student') === 'employee') {
            $employee = Employee::query()->where('employee_no', $number)->first();
            if (! $employee) {
                throw ValidationException::withMessages(['data.user_no' => "No employee has ID {$number}."]);
            }

            return ['student_id' => null, 'employee_id' => $employee->id];
        }

        $student = Student::query()->where('student_no', $number)->first();
        if (! $student) {
            throw ValidationException::withMessages(['data.user_no' => "No student has ID {$number}."]);
        }

        return ['student_id' => $student->id, 'employee_id' => null];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function message(array $data): array
    {
        return [
            'body' => $data['body'],
            'starts_on' => $data['starts_on'],
            'ends_on' => $data['ends_on'] ?? null,
            'targets' => array_values(array_intersect(array_keys(RegistrarMessage::TARGETS), $data['targets'] ?? [])),
        ];
    }

    /** "26-1100-241(FUENTES, KIM JOSHUA L. )", or who a message without a user is for. */
    private static function recipientLabel(RegistrarMessage $message): string
    {
        $person = $message->student ?? $message->employee;
        if ($person) {
            $middle = $person->middle_name ? ' '.mb_substr($person->middle_name, 0, 1).'.' : '';
            $number = $message->student?->student_no ?? $message->employee?->employee_no;

            return mb_strtoupper("{$number}({$person->last_name}, {$person->first_name}{$middle} )");
        }

        return collect(['All students', $message->department?->getLabel(), $message->program?->code, $message->gradeLevel?->name])->filter()->implode(' · ');
    }

    /** The student's course (department) or the employee's department. */
    private static function college(RegistrarMessage $message): ?string
    {
        if ($student = $message->student) {
            return $student->program?->code ?? ($student->gradeLevel?->department ?? $student->program?->department)?->getLabel();
        }

        return $message->employee?->department?->name;
    }
}
