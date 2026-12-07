<?php

namespace App\Modules\Students\Services;

use App\Modules\Students\Enums\StudentStatus;
use App\Modules\Students\Models\Guardian;
use App\Modules\Students\Models\Student;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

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
     * Register a new student and issue a student number.
     *
     * @param  array<string, mixed>  $data  student attributes
     * @param  array<int, array<string, mixed>>  $guardians  each: guardian attributes + relationship, is_primary
     */
    public function register(array $data, array $guardians = [], ?string $setupToken = null): Student
    {
        return DB::transaction(function () use ($data, $guardians, $setupToken) {
            $student = new Student($data);
            $student->student_no = $this->numbers->next();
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
