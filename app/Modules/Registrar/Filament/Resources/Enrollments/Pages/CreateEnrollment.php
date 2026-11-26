<?php

namespace App\Modules\Registrar\Filament\Resources\Enrollments\Pages;

use App\Modules\Registrar\Filament\Resources\Enrollments\EnrollmentResource;
use App\Modules\Registrar\Enums\LoadType;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\GradeLevel;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\Section;
use App\Modules\Registrar\Models\Term;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Students\Models\Student;
use Filament\Notifications\Notification;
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
        $service = app(EnrollmentService::class);

        try {
            $enrollment = $service->enroll(
                Student::query()->findOrFail($data['student_id']),
                Term::query()->findOrFail($data['term_id']),
                GradeLevel::query()->findOrFail($data['grade_level_id']),
                isset($data['program_id']) ? Program::query()->find($data['program_id']) : null,
                isset($data['section_id']) ? Section::query()->find($data['section_id']) : null,
                isset($data['curriculum_id']) ? Curriculum::query()->find($data['curriculum_id']) : null,
                // Irregular: only the ticked subjects; Block: the full curriculum load.
                (($data['load_type'] ?? null) instanceof LoadType ? $data['load_type'] : LoadType::tryFrom((string) ($data['load_type'] ?? ''))) === LoadType::Irregular
                    ? array_values((array) ($data['subject_ids'] ?? []))
                    : null,
            );
        } catch (ValidationException $e) {
            // Show the service's rule errors under the matching form fields.
            throw ValidationException::withMessages(
                collect($e->errors())->mapWithKeys(fn ($messages, $field) => ["data.{$field}" => $messages])->all()
            );
        }

        $this->skipped = $service->skippedSubjects();

        return $enrollment;
    }

    /** @var array<string, string> subjects left out for unmet prerequisites */
    public array $skipped = [];

    protected function getCreatedNotification(): ?Notification
    {
        if ($this->skipped === []) {
            return Notification::make()->success()->title('Student enrolled');
        }

        $lines = collect($this->skipped)->map(fn ($needs, $code) => "{$code} (needs {$needs})")->implode(', ');

        return Notification::make()->warning()->persistent()
            ->title('Student enrolled; some subjects were left out')
            ->body("Prerequisites not yet passed: {$lines}. Use Add subject with an override reason if the student may take them.");
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('view', ['record' => $this->record]);
    }
}
