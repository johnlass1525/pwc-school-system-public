<?php

namespace App\Modules\Accounting\Filament\Pages;

use App\Modules\Accounting\Filament\Pages\Receivables\StatementsOfAccount;
use App\Modules\Accounting\Services\LedgerService;
use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Registrar\Enums\ClassSchedule as ClassScheduleEnum;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Students\Models\Student;
use App\Support\Forms\YearSemesterPicker;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Student ledger, like the old system's ledger page: SY-term, student ID, "show ledger from start",
 * only tuition / only non-tuition; rows Date, Particulars, Collected by, Debit, Credit, Balance.
 */
class StudentLedger extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    protected static string|UnitEnum|null $navigationGroup = 'Fees & Assessment';

    protected static ?int $navigationSort = 50;

    protected static ?string $navigationLabel = 'Student ledger';

    protected static ?string $title = 'Student ledger';

    protected static ?string $slug = 'student-ledger';

    /** @var array<string, mixed> */
    public ?array $data = [];

    private array $memo = [];

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class) && (bool) auth()->user()?->can('fees.view');
    }

    public function mount(): void
    {
        $studentId = request()->integer('student') ?: null;
        $this->form->fill([
            'student_id' => $studentId,
            'enrollment_id' => $studentId ? $this->latestEnrollmentId($studentId) : null,
            'from_start' => false,
            'show' => 'all',
        ]);
    }

    /** The student's enrollments as school year + semester items. */
    private function enrollmentItems(): \Closure
    {
        return YearSemesterPicker::enrollments(fn () => Enrollment::query()->with('term.schoolYear')->where('student_id', $this->data['student_id'] ?? 0)->get());
    }

    private function latestEnrollmentId(int $studentId): ?int
    {
        return Enrollment::query()->where('student_id', $studentId)->latest('term_id')->latest('id')->value('id');
    }

    public function student(): ?Student
    {
        $id = $this->data['student_id'] ?? null;

        return $this->memo["student:{$id}"] ??= $id ? Student::query()->find($id) : null;
    }

    public function enrollment(): ?Enrollment
    {
        $id = $this->data['enrollment_id'] ?? null;
        $student = $this->data['student_id'] ?? 0;

        return $this->memo["enrollment:{$id}:{$student}"] ??= $id
            ? Enrollment::query()->with(['term', 'gradeLevel', 'program', 'curriculum'])->where('student_id', $student)->find($id)
            : null;
    }

    /** @return array<string, mixed> */
    public function ledgerData(): array
    {
        $student = $this->student();
        if (! $student) {
            return ['rows' => [], 'opening' => null];
        }
        $key = 'ledger:'.json_encode($this->data);

        return $this->memo[$key] ??= (function () use ($student) {
            $ledger = app(LedgerService::class);
            $accounts = $ledger->accounts($student);
            $enrollment = $this->enrollment();
            $show = $this->data['show'] ?? 'all';
            $rows = [];
            $opening = null;

            if ($this->data['from_start'] ?? false) {
                $balance = 0.0;
                foreach ($accounts as $a) {
                    $entries = $ledger->entries($a['enrollment'], $balance);
                    if ($entries !== []) {
                        $rows[] = ['heading' => $a['enrollment']->term->name];
                        array_push($rows, ...$entries);
                        $balance = end($entries)['balance'];
                    }
                }
            } elseif ($enrollment) {
                $opening = $ledger->oldAccounts($student, $enrollment->term);
                $rows = $ledger->entries($enrollment, $opening);
            }

            $rows = array_values(array_filter($rows, fn ($r) => isset($r['heading']) || $show === 'all' || ($show === 'tuition') === $r['tuition']));

            return [
                'student' => $student,
                'enrollment' => $enrollment,
                'rows' => $rows,
                'opening' => $opening,
                'balance' => round($accounts->sum('balance'), 2),
                'pending' => $ledger->pendingDownpayments($student),
            ];
        })();
    }

    private function course(): ?string
    {
        $e = $this->enrollment();
        if (! $e?->program) {
            return null;
        }

        return $e->program->code
            .($e->curriculum?->major ? ' - '.$e->curriculum->major : '')
            .($e->curriculum?->class_schedule === ClassScheduleEnum::Evening ? ' - EP' : '');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedSchema::make('form')]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Grid::make(['default' => 1, 'md' => 2])->schema([
                Select::make('student_id')
                    ->label('Student ID')
                    ->placeholder('Search by student ID or name')
                    ->searchable()
                    ->live()
                    ->getSearchResultsUsing(fn (string $search) => Student::query()
                        ->where(fn ($q) => $q->where('student_no', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%")
                            ->orWhere('first_name', 'like', "%{$search}%"))
                        ->orderBy('last_name')->limit(20)->get()
                        ->mapWithKeys(fn (Student $s) => [$s->id => "{$s->student_no} - {$s->full_name}"]))
                    ->getOptionLabelUsing(fn ($value) => ($s = Student::find($value)) ? "{$s->student_no} - {$s->full_name}" : null)
                    ->afterStateUpdated(function (Set $set, Get $get, $state) {
                        $this->memo = [];
                        $id = $state ? $this->latestEnrollmentId((int) $state) : null;
                        $set('enrollment_id', $id);
                        $set(YearSemesterPicker::yearField('enrollment_id'), YearSemesterPicker::yearOf($this->enrollmentItems()($get), $id));
                    }),
                ...YearSemesterPicker::tap(YearSemesterPicker::make('enrollment_id', $this->enrollmentItems()),
                    fn (Select $semester) => $semester->live()->afterStateUpdated(fn () => $this->memo = [])),
                Toggle::make('from_start')->label('Show ledger from start')->live()->afterStateUpdated(fn () => $this->memo = []),
                ToggleButtons::make('show')->label('Show')->inline()->live()
                    ->options(['all' => 'All', 'tuition' => 'Only tuition', 'non_tuition' => 'Only non-tuition'])
                    ->afterStateUpdated(fn () => $this->memo = []),
            ]),
            Section::make(fn () => $this->student() ? 'Student ID: '.$this->student()->student_no.' · '.mb_strtoupper($this->student()->full_name) : 'Ledger')
                ->description(fn () => ($e = $this->enrollment())
                    ? 'Course/Major: '.($this->course() ?? '-').' · Current year (term): '.($e->gradeLevel?->name ?? '-').' ('.$e->term->type->getLabel().')'
                    : null)
                ->visible(fn () => $this->student() !== null)
                ->schema([
                    View::make('accounting::ledger')->viewData(fn () => $this->ledgerData()),
                    Actions::make([
                        Action::make('statement')->label('Print ledger')->icon(Heroicon::OutlinedPrinter)->color('gray')
                            ->url(fn () => route('fees-documents.statement', $this->data['student_id']), shouldOpenInNewTab: true),
                        Action::make('statementOfAccount')->label('Statement of account')->icon(Heroicon::OutlinedEnvelope)->color('gray')
                            ->visible(fn () => $this->enrollment() !== null && StatementsOfAccount::canAccess())
                            ->url(fn () => route('receivables-documents.statement', $this->data['enrollment_id']), shouldOpenInNewTab: true),
                        Action::make('assessment')->label('View assessment detail')->link()->icon(Heroicon::OutlinedCalculator)
                            ->visible(fn () => $this->enrollment() !== null && Assessment::canAccess())
                            ->url(fn () => Assessment::getUrl(['enrollment' => $this->data['enrollment_id']])),
                        Action::make('pay')->label('Go to payment')->link()->icon(Heroicon::OutlinedBanknotes)
                            ->visible(fn () => Payment::canAccess())
                            ->url(fn () => Payment::getUrl(['student' => $this->data['student_id']])),
                    ]),
                ]),
        ]);
    }
}
