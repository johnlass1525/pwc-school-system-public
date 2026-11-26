<?php

namespace App\Modules\Registrar\Filament\Resources\Enrollments\Pages;

use App\Modules\Registrar\Filament\Resources\Enrollments\EnrollmentResource;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\GradeLevel;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\Section;
use App\Modules\Registrar\Models\Term;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Students\Models\Student;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class CreateEnrollment extends CreateRecord
{
    protected static string $resource = EnrollmentResource::class;

    protected static ?string $title = 'Enroll student';

    /** "Enroll" from a student profile passes ?student=<id>. */
    protected function afterFill(): void
    {
        if ($studentId = request()->integer('student')) {
            $this->data['student_id'] = $studentId;
        }
    }

    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(EnrollmentService::class)->enroll(
                Student::query()->findOrFail($data['student_id']),
                Term::query()->findOrFail($data['term_id']),
                GradeLevel::query()->findOrFail($data['grade_level_id']),
                isset($data['program_id']) ? Program::query()->find($data['program_id']) : null,
                isset($data['section_id']) ? Section::query()->find($data['section_id']) : null,
                isset($data['curriculum_id']) ? Curriculum::query()->find($data['curriculum_id']) : null,
            );
        } catch (ValidationException $e) {
            // Show the service's rule errors under the matching form fields.
            throw ValidationException::withMessages(
                collect($e->errors())->mapWithKeys(fn ($messages, $field) => ["data.{$field}" => $messages])->all()
            );
        }
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Student enrolled';
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('view', ['record' => $this->record]);
    }
}
