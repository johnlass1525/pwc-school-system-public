<?php

namespace App\Modules\Accounting\Services;

use App\Models\User;
use App\Modules\Accounting\Enums\AdjustmentType;
use App\Modules\Accounting\Enums\LineKind;
use App\Modules\Accounting\Enums\PaymentStatus;
use App\Modules\Accounting\Imports\OldBalancesImport;
use App\Modules\Accounting\Models\FeeAdjustment;
use App\Modules\Accounting\Models\PaymentLine;
use App\Modules\Registrar\Enums\EnrollmentStatus;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\GradeLevel;
use App\Modules\Registrar\Models\Term;
use App\Modules\Registrar\Services\OldStudentRecordService;
use App\Modules\Students\Models\Student;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;
use Throwable;

/**
 * Old balances: what students still owed in the old system, carried over once (Receivables > Old Balances).
 * Each balance is an "Old balance" fee adjustment on an old-record term account (the school year / semester it is
 * from, made like Old Student Data's), so the Student Ledger, receivables, statements of account ("old accounts")
 * and the books (Dr Accounts Receivable, Cr Retained Earnings, dated as of the cut-off) include it, and a payment on
 * account settles it first, being the oldest term.
 */
class OldBalanceService
{
    /** Accepted headers (slugged, as the heading row reads them) for each field. */
    public const COLUMNS = [
        'student_no' => ['student_no', 'student_id', 'student_number', 'id_no', 'id_number', 'student_id_no', 'idno'],
        'school_year' => ['school_year', 'sy', 's_y', 'schoolyear', 'year'],
        'semester' => ['semester', 'sem', 'term'],
        'grade_level' => ['grade_level', 'year_level', 'level', 'grade', 'yr_level'],
        'amount' => ['amount', 'balance', 'old_balance', 'amount_due', 'balance_due'],
        'description' => ['description', 'particulars', 'remarks'],
    ];

    public function __construct(private OldStudentRecordService $records) {}

    /**
     * Rows of an Excel / CSV file: student no., school year, semester (blank = full year), year level (optional),
     * amount, description (optional).
     *
     * @return list<array{line: int, student_no: string, school_year: string, semester: string, grade_level: string, amount: string, description: string}>
     *
     * @throws ValidationException
     */
    public function read(string $path): array
    {
        try {
            $rows = Excel::toCollection(new OldBalancesImport, $path)->first() ?? collect();
        } catch (Throwable) {
            throw ValidationException::withMessages(['file' => 'The file could not be read. Upload an Excel (.xlsx, .xls) or CSV file.']);
        }
        $rows = $rows->filter(fn ($row) => collect($row)->filter(fn ($v) => trim((string) $v) !== '')->isNotEmpty())->values();
        if ($rows->isEmpty()) {
            throw ValidationException::withMessages(['file' => 'The file has no rows.']);
        }

        $headers = array_keys($rows->first()->toArray());
        $column = fn (string $field) => collect(self::COLUMNS[$field])->first(fn ($c) => in_array($c, $headers, true));
        $missing = collect(['student_no', 'school_year', 'amount'])->reject(fn ($f) => $column($f) !== null);
        if ($missing->isNotEmpty()) {
            throw ValidationException::withMessages(['file' => 'The file needs the columns Student No, School Year and Amount (and optionally Semester, Year Level, Description). Found: '.implode(', ', $headers)]);
        }

        return $rows->map(function ($row, int $i) use ($column) {
            $value = fn (string $field) => ($c = $column($field)) ? trim((string) ($row[$c] ?? '')) : '';

            return [
                'line' => $i + 2, // the heading is line 1
                'student_no' => $value('student_no'),
                'school_year' => $value('school_year'),
                'semester' => $value('semester'),
                'grade_level' => $value('grade_level'),
                'amount' => $value('amount'),
                'description' => $value('description'),
            ];
        })->all();
    }

    /**
     * Checks each row: the student, school year and semester, year level and amount, and that the student has no old
     * balance for that term yet. A row with an error is listed but not imported.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>> each row with student_id, student, school_year, type, term, grade_level_id, level, amount, description and error (null when it can be imported)
     */
    public function check(array $rows): array
    {
        $students = Student::query()->with('gradeLevel')
            ->whereIn('student_no', collect($rows)->pluck('student_no')->filter()->unique())
            ->get()->keyBy(fn (Student $s) => mb_strtoupper($s->student_no));
        $levels = GradeLevel::query()->get();
        $seen = [];

        return collect($rows)->map(function (array $row) use ($students, $levels, &$seen) {
            $student = $students->get(mb_strtoupper((string) $row['student_no']));
            $year = self::schoolYear((string) $row['school_year']);
            $type = self::semester((string) ($row['semester'] ?? ''));
            $amount = self::amount((string) $row['amount']);
            $level = filled($row['grade_level'] ?? null)
                ? $levels->first(fn (GradeLevel $l) => in_array(mb_strtoupper(trim((string) $row['grade_level'])), [mb_strtoupper($l->code), mb_strtoupper($l->name)], true))
                : null;
            $level ??= blank($row['grade_level'] ?? null) && $student ? $this->levelFor($student) : null;

            $error = match (true) {
                $row['student_no'] === '' => 'No student no.',
                ! $student => "No student with ID {$row['student_no']}.",
                ! $year => "School year \"{$row['school_year']}\" (write it as 2024-2025).",
                ! $type => "Semester \"{$row['semester']}\" (1st, 2nd, Summer, or blank for a full year).",
                filled($row['grade_level'] ?? null) && ! $level => "Year level \"{$row['grade_level']}\" is not in the system.",
                ! $level => 'The student has no year level; add a Year Level column.',
                $amount === null => "Amount \"{$row['amount']}\" (a number above zero).",
                default => null,
            };
            $key = $student && $year && $type ? "{$student->id}|{$year}|{$type->value}" : null;
            if (! $error && isset($seen[$key])) {
                $error = "Repeated in the file (line {$seen[$key]}).";
            }
            if (! $error) {
                $error = $this->termProblem($student, $year, $type);
            }
            if ($key) {
                $seen[$key] ??= $row['line'] ?? null;
            }

            return [
                ...$row,
                'student_id' => $student?->id,
                'student' => $student ? "{$student->student_no} · {$student->full_name}" : (string) $row['student_no'],
                'school_year' => $year ?? (string) $row['school_year'],
                'type' => $type?->value,
                'term' => $year && $type ? self::termLabel($year, $type) : trim("{$row['school_year']} {$row['semester']}"),
                'grade_level_id' => $level?->id,
                'level' => $level?->name ?? (string) ($row['grade_level'] ?? ''),
                'amount' => $amount ?? 0.0,
                'description' => trim((string) ($row['description'] ?? '')),
                'error' => $error,
            ];
        })->all();
    }

    /**
     * Imports the rows without an error (checked again), as of the cut-off date. All or nothing.
     *
     * @param  list<array<string, mixed>>  $rows  rows of read()
     * @return array{imported: int, amount: float, skipped: int}
     */
    public function import(array $rows, string $asOf, ?User $by = null, string $source = 'Excel import'): array
    {
        $checked = collect($this->check($rows));
        $valid = $checked->whereNull('error');
        if ($valid->isEmpty()) {
            throw ValidationException::withMessages(['file' => 'No row can be imported; fix the errors in the file and upload it again.']);
        }

        DB::transaction(function () use ($valid, $asOf, $by, $source) {
            foreach ($valid as $row) {
                $this->save($row, $asOf, $by, $source);
            }
        });

        return ['imported' => $valid->count(), 'amount' => round((float) $valid->sum('amount'), 2), 'skipped' => $checked->count() - $valid->count()];
    }

    /**
     * One old balance, entered on the page.
     *
     * @param  array{student_id: int, school_year: string, semester?: ?string, grade_level_id?: ?int, amount: float|string, description?: ?string, as_of: string}  $data
     *
     * @throws ValidationException
     */
    public function add(array $data, ?User $by = null): FeeAdjustment
    {
        $student = Student::query()->findOrFail($data['student_id']);
        $level = filled($data['grade_level_id'] ?? null) ? GradeLevel::query()->find($data['grade_level_id']) : null;
        $row = $this->check([[
            'line' => 1, 'student_no' => $student->student_no, 'school_year' => (string) $data['school_year'],
            'semester' => (string) ($data['semester'] ?? ''), 'grade_level' => $level?->code ?? '',
            'amount' => (string) $data['amount'], 'description' => (string) ($data['description'] ?? ''),
        ]])[0];
        if ($row['error']) {
            throw ValidationException::withMessages(['amount' => $row['error']]);
        }

        return DB::transaction(fn () => $this->save($row, $data['as_of'], $by, 'Entered on Old Balances'));
    }

    /**
     * Removes an old balance (soft delete; the books entry is reversed), and the old-record term account it made
     * when nothing else is on it. Refused once an OR paid part of it.
     *
     * @throws ValidationException
     */
    public function remove(FeeAdjustment $balance): void
    {
        abort_unless($balance->type === AdjustmentType::OldBalance, 404);
        $paid = PaymentLine::query()->with('payment')->where('enrollment_id', $balance->enrollment_id)
            ->where('kind', '!=', LineKind::Other->value)
            ->whereHas('payment', fn ($q) => $q->where('status', PaymentStatus::Valid))
            ->get();
        if ($paid->isNotEmpty()) {
            throw ValidationException::withMessages(['balance' => 'OR '.$paid->pluck('payment.or_no')->unique()->implode(', ').' paid part of this old balance; cancel or modify the OR first.']);
        }

        DB::transaction(function () use ($balance) {
            $balance->delete();
            $enrollment = $balance->enrollment;
            if ($enrollment && $enrollment->is_old_record && $enrollment->remarks === 'Old balance'
                && ! $enrollment->subjects()->exists()
                && ! FeeAdjustment::query()->where('enrollment_id', $enrollment->id)->exists()
                && ! PaymentLine::query()->where('enrollment_id', $enrollment->id)->exists()) {
                $enrollment->delete();
            }
        });
    }

    /**
     * The cut-off date old balances are carried over as of: the day before the current school year starts.
     */
    public static function defaultAsOf(): string
    {
        $start = Term::current()?->schoolYear?->starts_on;

        return ($start ? $start->copy()->subDay() : today())->toDateString();
    }

    /** "2024-2025", "SY 2024 - 2025", "2024-25" or "2024" → "2024-2025"; null when it isn't a school year. */
    public static function schoolYear(string $value): ?string
    {
        $value = trim(preg_replace('/^(s\.?\s*y\.?|school\s+year)\s*/i', '', trim($value)));
        if (preg_match('/^(\d{4})\s*[-\/–]\s*(\d{2}|\d{4})$/u', $value, $m)) {
            $end = strlen($m[2]) === 2 ? (int) (substr($m[1], 0, 2).$m[2]) : (int) $m[2];

            return $end === (int) $m[1] + 1 ? "{$m[1]}-{$end}" : null;
        }
        if (preg_match('/^(\d{4})(\.0+)?$/', $value, $m) && (int) $m[1] > 1950) {
            return $m[1].'-'.((int) $m[1] + 1);
        }

        return null;
    }

    /** "1st", "First semester", "1", "2nd", "Summer", blank / "Full year" → the term type; null when not understood. */
    public static function semester(string $value): ?TermType
    {
        $value = mb_strtolower(trim($value));

        return match (true) {
            $value === '' || (bool) preg_match('/^(full|whole|annual|fy|n\/?a|-)/', $value) => TermType::FullYear,
            (bool) preg_match('/^(1|1st|first|i\b)/', $value) => TermType::FirstSemester,
            (bool) preg_match('/^(2|2nd|second|ii\b)/', $value) => TermType::SecondSemester,
            (bool) preg_match('/^(3|summer|mid)/', $value) => TermType::Summer,
            default => null,
        };
    }

    /** "12,500.50", "₱1,000" → 12500.5; null when not a number above zero. */
    public static function amount(string $value): ?float
    {
        $value = str_replace([',', '₱', 'PHP', 'Php', ' '], '', trim($value));
        if (! is_numeric($value) || round((float) $value, 2) <= 0) {
            return null;
        }

        return round((float) $value, 2);
    }

    public static function termLabel(string $schoolYear, TermType $type): string
    {
        return $type === TermType::FullYear ? "S.Y. {$schoolYear}" : "S.Y. {$schoolYear} {$type->getLabel()}";
    }

    /** The year level an old balance is filed under when the file has none: the student's last term before, else theirs now. */
    private function levelFor(Student $student): ?GradeLevel
    {
        return Enrollment::query()->with('gradeLevel')->where('student_id', $student->id)->latest('term_id')->first()?->gradeLevel
            ?? $student->gradeLevel;
    }

    /** Why an old balance can't go on the term, or null. */
    private function termProblem(Student $student, string $year, TermType $type): ?string
    {
        $enrollments = Enrollment::query()->where('student_id', $student->id)
            ->whereHas('term', fn ($q) => $q->where('type', $type->value)->whereHas('schoolYear', fn ($y) => $y->where('name', $year)))
            ->get();
        if ($enrollments->contains(fn (Enrollment $e) => ! $e->is_old_record)) {
            return 'The student is enrolled in '.self::termLabel($year, $type).' in this system; add the balance there as an added charge (Fee Adjustments).';
        }
        $existing = FeeAdjustment::query()->whereIn('enrollment_id', $enrollments->modelKeys())->where('type', AdjustmentType::OldBalance->value)->first();

        return $existing ? 'Already has an old balance for '.self::termLabel($year, $type).' (₱'.number_format((float) $existing->amount, 2).'); remove it first to replace it.' : null;
    }

    /** @param  array<string, mixed>  $row  a checked row without an error */
    private function save(array $row, string $asOf, ?User $by, string $source): FeeAdjustment
    {
        $type = TermType::from($row['type']);
        $term = $this->records->term($row['school_year'], $type);
        $student = Student::query()->findOrFail($row['student_id']);
        $enrollment = Enrollment::query()->where('student_id', $student->id)->where('term_id', $term->id)->where('is_old_record', true)->first()
            ?? Enrollment::query()->create([
                'student_id' => $student->id,
                'term_id' => $term->id,
                'grade_level_id' => $row['grade_level_id'],
                'program_id' => $student->program_id,
                'curriculum_id' => $student->curriculum_id,
                'status' => EnrollmentStatus::Completed,
                'is_old_record' => true,
                'remarks' => 'Old balance',
            ]);

        return FeeAdjustment::query()->create([
            'enrollment_id' => $enrollment->id,
            'type' => AdjustmentType::OldBalance,
            'description' => $row['description'] !== '' ? $row['description'] : 'Old balance '.self::termLabel($row['school_year'], $type),
            'amount' => $row['amount'],
            'reason' => $source,
            'adjusted_on' => Carbon::parse($asOf)->toDateString(),
            'adjusted_by' => $by?->id,
        ]);
    }

    /**
     * Old balances with what is left of each (old-record term accounts), newest first.
     *
     * @return Collection<int, array{balance: FeeAdjustment, paid: float, remaining: float}>
     */
    public function summary(): Collection
    {
        $balances = FeeAdjustment::query()->with(['enrollment.student', 'enrollment.term.schoolYear', 'enrollment.gradeLevel'])
            ->where('type', AdjustmentType::OldBalance->value)->get();
        $paid = PaymentLine::query()->whereIn('enrollment_id', $balances->pluck('enrollment_id'))
            ->where('kind', '!=', LineKind::Other->value)
            ->whereHas('payment', fn ($q) => $q->where('status', PaymentStatus::Valid))
            ->groupBy('enrollment_id')->selectRaw('enrollment_id, sum(amount) as total')->pluck('total', 'enrollment_id');

        return $balances->map(fn (FeeAdjustment $b) => [
            'balance' => $b,
            'paid' => round((float) ($paid[$b->enrollment_id] ?? 0), 2),
            'remaining' => round((float) $b->amount - (float) ($paid[$b->enrollment_id] ?? 0), 2),
        ]);
    }
}
