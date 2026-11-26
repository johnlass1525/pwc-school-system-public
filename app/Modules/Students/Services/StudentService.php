<?php

namespace App\Modules\Students\Services;

use App\Modules\Students\Enums\StudentStatus;
use App\Modules\Students\Models\Guardian;
use App\Modules\Students\Models\Student;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class StudentService
{
    public function __construct(private StudentNumberService $numbers) {}

    /**
     * Register a new student and issue a student number.
     *
     * @param  array<string, mixed>  $data  student attributes
     * @param  array<int, array<string, mixed>>  $guardians  each: guardian attributes + relationship, is_primary
     */
    public function register(array $data, array $guardians = []): Student
    {
        return DB::transaction(function () use ($data, $guardians) {
            $student = new Student($data);
            $student->student_no = $this->numbers->next();
            $student->status ??= StudentStatus::Active;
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
