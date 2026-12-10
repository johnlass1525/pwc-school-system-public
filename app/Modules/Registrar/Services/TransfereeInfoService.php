<?php

namespace App\Modules\Registrar\Services;

use App\Models\User;
use App\Modules\Registrar\Models\TransfereeInfo;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Services\CriticalInfoService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Transferee Info Maintenance: the transfer details of a transferee, plus the school record fields they rely on (school
 * transferred from, school year last attended, previous course). Those are critical information, so a change to them
 * needs a reason and is logged through CriticalInfoService (like Admission > Change critical info).
 */
class TransfereeInfoService
{
    /** @var list<string> school record fields edited here */
    public const RECORD_FIELDS = ['last_school', 'last_school_year', 'previous_course'];

    public function __construct(private CriticalInfoService $criticalInfo) {}

    /**
     * @param  array<string, mixed>  $data  school record fields, transfer details, and reason (needed when the school record changes)
     *
     * @throws ValidationException
     */
    public function save(Student $student, array $data, ?User $by = null): TransfereeInfo
    {
        $valid = Validator::make($data, [
            'last_school' => 'nullable|string|max:255',
            'last_school_year' => ['nullable', 'string', 'regex:/^\d{4}-\d{4}$/'],
            'previous_course' => 'nullable|string|max:255',
            'school_address' => 'nullable|string|max:255',
            'last_year_level' => 'nullable|string|max:60',
            'transfer_reason' => 'nullable|string|max:255',
            'honorable_dismissal_on' => 'nullable|date|before_or_equal:today',
            'records_received_on' => 'nullable|date|before_or_equal:today',
            'remarks' => 'nullable|string|max:2000',
            'reason' => 'nullable|string|max:255',
        ], ['last_school_year.regex' => 'Write the school year as 2024-2025.'], [
            'last_school' => 'school transferred from', 'last_school_year' => 'school year last attended',
            'honorable_dismissal_on' => 'honorable dismissal date', 'records_received_on' => 'records received date',
        ])->validate();
        $clean = fn ($value) => filled($value) ? trim((string) $value) : null;

        $record = collect(self::RECORD_FIELDS)->mapWithKeys(fn (string $field) => [$field => $clean($valid[$field] ?? null)])->all();
        $recordChanged = collect($record)->contains(fn ($value, string $field) => $value !== $clean($student->getAttribute($field)));

        return DB::transaction(function () use ($student, $valid, $record, $recordChanged, $clean, $by) {
            if ($recordChanged) {
                if (blank($valid['reason'] ?? null)) {
                    throw ValidationException::withMessages(['reason' => 'Give the reason for changing the school record (school, school year or course).']);
                }
                $this->criticalInfo->changeEntryInfo($student, [
                    'admitted_on' => $student->admitted_on?->toDateString(),
                    'entry_term_id' => $student->entry_term_id,
                    'public_school' => $student->public_school,
                    'entry_remarks' => $student->entry_remarks,
                    ...$record,
                ], $valid['reason']);
            }

            $info = $student->transfereeInfo()->first() ?? new TransfereeInfo(['student_id' => $student->id]);
            $info->fill([
                'school_address' => $clean($valid['school_address'] ?? null),
                'last_year_level' => $clean($valid['last_year_level'] ?? null),
                'transfer_reason' => $clean($valid['transfer_reason'] ?? null),
                'honorable_dismissal_on' => $valid['honorable_dismissal_on'] ?? null,
                'records_received_on' => $valid['records_received_on'] ?? null,
                'remarks' => $clean($valid['remarks'] ?? null),
                'updated_by' => $by?->id,
            ])->save();

            return $info;
        });
    }
}
