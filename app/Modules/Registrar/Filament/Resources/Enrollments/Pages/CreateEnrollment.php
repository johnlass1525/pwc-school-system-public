<?php

namespace App\Modules\Registrar\Filament\Resources\Enrollments\Pages;

use App\Modules\Accounting\Filament\Pages\Assessment;
use App\Modules\Registrar\Enums\LoadType;
use App\Modules\Registrar\Filament\Resources\Enrollments\EnrollmentResource;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\GradeLevel;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\Section;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Models\Term;
use App\Modules\Registrar\Services\ChangeOfSubjectsService;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Students\Models\Student;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Components\Text;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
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
                (array) ($data['subject_sections'] ?? []),
            );
        } catch (ValidationException $e) {
            // Show the service's rule errors under the matching form fields.
            throw ValidationException::withMessages(
                collect($e->errors())->mapWithKeys(fn ($messages, $field) => ["data.{$field}" => $messages])->all()
            );
        }

        $this->skipped = $service->skippedSubjects();
        $this->unscheduled = $service->unscheduledSubjects();

        return $enrollment;
    }

    /** @var array<string, string> subjects left out for unmet prerequisites */
    public array $skipped = [];

    /** @var array<int, string> subjects left out because no class schedule offers them */
    public array $unscheduled = [];

    protected function getCreatedNotification(): ?Notification
    {
        if ($this->skipped === [] && $this->unscheduled === []) {
            return Notification::make()->success()->title('Student enrolled');
        }

        $body = [];
        if ($this->skipped !== []) {
            $lines = collect($this->skipped)->map(fn ($needs, $code) => "{$code} (needs {$needs})")->implode(', ');
            $body[] = "Prerequisites not yet passed: {$lines}. Use Add subject with an override reason if the student may take them.";
        }
        if ($this->unscheduled !== []) {
            $body[] = 'No class schedule in the section: '.implode(', ', $this->unscheduled).'. Add them on Add subjects once a section offers them.';
        }

        return Notification::make()->warning()->persistent()
            ->title('Student enrolled; some subjects were left out')
            ->body(implode(' ', $body));
    }

    /**
     * Advising popup: the sections that schedule the subject this semester, with days, time, room, instructor and seats.
     * Full sections and those clashing with the subjects already chosen can't be picked.
     */
    public function chooseSectionAction(): Action
    {
        $choices = fn (array $arguments) => $this->sectionChoices((int) ($arguments['subject'] ?? 0));

        return Action::make('chooseSection')
            ->modalHeading(fn (array $arguments) => ($s = Subject::query()->find($arguments['subject'] ?? 0)) ? "{$s->code} - {$s->name}" : 'Choose section')
            ->modalDescription('Choose the section the student takes this subject in.')
            ->modalWidth('2xl')
            ->modalSubmitActionLabel('Select')
            ->fillForm(fn (array $arguments) => ['section_id' => ($this->data['subject_sections'] ?? [])[$arguments['subject'] ?? 0] ?? null])
            ->schema(fn (array $arguments) => [
                Radio::make('section_id')
                    ->label('Section and schedule')
                    ->options(fn () => $choices($arguments)->mapWithKeys(fn ($c) => [$c['section']->id => $c['label']])->all())
                    ->descriptions(fn () => $choices($arguments)->mapWithKeys(fn ($c) => [$c['section']->id => $c['description']])->all())
                    ->disableOptionWhen(fn (string $value) => (bool) ($choices($arguments)->first(fn ($c) => (string) $c['section']->id === $value)['blocked'] ?? false))
                    ->required(fn () => $this->schedulesRequired())
                    ->visible(fn () => $choices($arguments)->isNotEmpty()),
                Text::make(fn () => $this->schedulesRequired()
                    ? 'No section has a class schedule for this subject this semester, so it can\'t be enrolled yet. Set it up on Class programs first.'
                    : 'No section has a class schedule for this subject this semester; a section can be assigned later.')
                    ->visible(fn () => $choices($arguments)->isEmpty()),
            ])
            ->action(function (array $data, array $arguments, Action $action) {
                $id = (string) $arguments['subject'];
                if (empty($data['section_id']) && $this->schedulesRequired()) {
                    Notification::make()->warning()->title('No section to choose')->body('This subject has no class schedule this semester yet.')->send();
                    $action->halt();
                }
                $ids = array_map('strval', (array) ($this->data['subject_ids'] ?? []));
                if (! in_array($id, $ids, true)) {
                    $ids[] = $id;
                }
                $sections = (array) ($this->data['subject_sections'] ?? []);
                $sections[$id] = $data['section_id'] ?? null;
                $this->data['subject_ids'] = $ids;
                $this->data['subject_sections'] = $sections;
            });
    }

    /** Take a subject off the advised list. */
    public function removeAdvisedSubject(int|string $subject): void
    {
        $this->data['subject_ids'] = array_values(array_filter(array_map('strval', (array) ($this->data['subject_ids'] ?? [])), fn ($id) => $id !== (string) $subject));
        $sections = (array) ($this->data['subject_sections'] ?? []);
        unset($sections[$subject]);
        $this->data['subject_sections'] = $sections;
    }

    private function schedulesRequired(): bool
    {
        return EnrollmentService::requiresSchedule(GradeLevel::query()->find($this->data['grade_level_id'] ?? null));
    }

    /** @return Collection<int, array{section: Section, label: string, description: string, blocked: bool}> */
    private function sectionChoices(int $subjectId): Collection
    {
        $termId = (int) ($this->data['term_id'] ?? 0);
        $curriculum = Curriculum::query()->find($this->data['curriculum_id'] ?? null);
        $service = app(ChangeOfSubjectsService::class);
        $chosen = array_intersect_key((array) ($this->data['subject_sections'] ?? []), array_flip(array_map('strval', (array) ($this->data['subject_ids'] ?? []))));

        return $service->sectionChoices($termId, $subjectId, $curriculum)->map(fn (array $c) => ['section' => $c['section']]
            + ChangeOfSubjectsService::describeChoice($c, $service->clashesWith($termId, $chosen, $subjectId, $c['section']->id)));
    }

    /**
     * After advising, the Assessment page opens on this enrollment so the assessment can be saved (user request
     * 2026-12-18); staff who can't assess go to the enrollment as before.
     */
    protected function getRedirectUrl(): string
    {
        return Assessment::canAccess() && Assessment::canAssess()
            ? Assessment::getUrl(['enrollment' => $this->record->getKey()])
            : $this->getResource()::getUrl('view', ['record' => $this->record]);
    }
}
