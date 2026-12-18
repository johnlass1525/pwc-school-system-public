<?php

namespace App\Modules\Students\Services;

use App\Modules\Accounting\Enums\PaymentStatus;
use App\Modules\Accounting\Models\Payment;
use App\Modules\Students\Enums\StudentStatus;
use App\Modules\Students\Models\Guardian;
use App\Modules\Students\Models\Student;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StudentService
{
    public function __construct(private StudentNumberService $numbers) {}

    /**
     * Students already in the system whose last name (and first name, once typed) starts with the given text,
     * so the encoder on Registration sees the student is already registered. Needs at least 2 letters of the last name.
     *
     * @return Collection<int, Student>
     */
    public function similarNames(?string $lastName, ?string $firstName = null, int $limit = 8): Collection
    {
        $lastName = trim((string) $lastName);
        $firstName = trim((string) $firstName);
        if (mb_strlen($lastName) < 2) {
            return new Collection;
        }

        $startsWith = fn (string $text): string => addcslashes($text, '\\%_').'%';

        return Student::query()
            ->with(['gradeLevel', 'program'])
            ->where('last_name', 'like', $startsWith($lastName))
            ->when($firstName !== '', fn ($query) => $query->where('first_name', 'like', $startsWith($firstName)))
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->limit($limit)
            ->get();
    }

    /**
     * Register a new student with a temporary ID (the official number comes at enrollment, see makeOfficial).
     *
     * @param  array<string, mixed>  $data  student attributes
     * @param  array<int, array<string, mixed>>  $guardians  each: guardian attributes + relationship, is_primary
     */
    public function register(array $data, array $guardians = [], ?string $setupToken = null): Student
    {
        return DB::transaction(function () use ($data, $guardians, $setupToken) {
            $student = new Student($data);
            $student->student_no = $this->numbers->nextTemporary();
            $student->is_temporary = true;
            $student->status ??= StudentStatus::Active;
            $student->portal_requires_setup = true;
            $student->portal_setup_code_hash = $setupToken === null ? null : hash('sha256', $setupToken);
            $student->save();

            foreach ($guardians as $guardianData) {
                $this->addGuardian($student, $guardianData);
            }

            return $student;
        });
    }

    /**
     * First enrollment: a student with a temporary ID gets the official YY-NNNN-NNN number; the temporary ID is kept
     * in temporary_no. Nothing happens for students who already have an official number.
     */
    public function makeOfficial(Student $student): Student
    {
        if (! $student->is_temporary) {
            return $student;
        }
        $student->forceFill([
            'temporary_no' => $student->student_no,
            'student_no' => $this->numbers->next(),
            'is_temporary' => false,
        ])->save();

        return $student;
    }

    /**
     * Delete (archive) a temporary student who did not pursue enrollment. Refused once enrolled or while an official
     * receipt of theirs is valid (cancel or refund the downpayment first). The temporary ID is never reused.
     */
    public function deleteTemporary(Student $student): void
    {
        if (! $student->is_temporary || $student->enrollments()->withTrashed()->exists()) {
            throw ValidationException::withMessages(['student' => "{$student->full_name} is already enrolled; only temporary students can be deleted here."]);
        }
        if (Payment::query()->where('student_id', $student->id)->where('status', PaymentStatus::Valid)->exists()) {
            throw ValidationException::withMessages(['student' => "{$student->full_name} has a valid official receipt. Cancel or refund it first."]);
        }
        $student->delete();
    }

    /**
     * Create a guardian (or reuse one by id) and link it to the student.
     *
     * @param  array<string, mixed>  $data  guardian attributes or guardian_id, plus relationship, is_primary
     */
    public function addGuardian(Student $student, array $data): Guardian
    {
        $pivot = [
            'relationship' => $data['relationship'] ?? 'guardian',
            'is_primary' => (bool) ($data['is_primary'] ?? false),
        ];

        $guardian = isset($data['guardian_id'])
            ? Guardian::query()->findOrFail($data['guardian_id'])
            : Guardian::query()->create(Arr::except($data, ['relationship', 'is_primary', 'guardian_id']));

        $student->guardians()->syncWithoutDetaching([$guardian->id => $pivot]);

        if ($pivot['is_primary']) {
            $this->setPrimaryGuardian($student, $guardian);
        }

        return $guardian;
    }

    /** A student has at most one primary guardian (the default contact). */
    public function setPrimaryGuardian(Student $student, Guardian $guardian): void
    {
        DB::transaction(function () use ($student, $guardian) {
            $student->guardians()->newPivotQuery()->update(['is_primary' => false]);
            $student->guardians()->updateExistingPivot($guardian->id, ['is_primary' => true]);
        });
    }

    public function changeStatus(Student $student, StudentStatus $status): Student
    {
        $student->status = $status;
        $student->save(); // audited

        return $student;
    }
}
