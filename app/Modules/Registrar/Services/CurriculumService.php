<?php

namespace App\Modules\Registrar\Services;

use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\CurriculumSubject;
use App\Modules\Registrar\Models\Enrollment;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CurriculumService
{
    /**
     * Start a new curriculum version from an existing one (all subjects copied).
     *
     * @param  array<string, mixed>  $data  code, name, effective_school_year?, reference?
     */
    public function duplicate(Curriculum $source, array $data, bool $closeSource = false): Curriculum
    {
        return DB::transaction(function () use ($source, $data, $closeSource) {
            $copy = Curriculum::query()->create([
                ...Arr::only($data, ['code', 'name', 'effective_school_year', 'reference', 'notes']),
                'department' => $source->department,
                'program_id' => $source->program_id,
                'major' => $source->major,
                'class_schedule' => $source->class_schedule,
                'is_active' => true,
                'notes' => $data['notes'] ?? "Copied from {$source->code}.",
            ]);

            $source->subjects()->with(['prerequisites', 'corequisites', 'options'])->get()->each(function (CurriculumSubject $row) use ($copy) {
                $new = $copy->subjects()->create($row->only(['grade_level_id', 'term_type', 'term', 'standing_grade_level_id', 'subject_id', 'sort_order']));
                $new->prerequisites()->sync($row->prerequisites->pluck('id'));
                $new->corequisites()->sync($row->corequisites->pluck('id'));
                $new->options()->sync($row->options->pluck('id'));
            });

            if ($closeSource) {
                $source->update(['is_active' => false]);
            }

            return $copy;
        });
    }

    /**
     * Fill a new Preschool, Elementary or Junior High curriculum with the department's grade-level subject lists
     * (Grade/Year levels). Subjects already in the curriculum are skipped.
     *
     * @return int subjects copied
     */
    public function copyGradeLevelSubjects(Curriculum $curriculum): int
    {
        if (! $curriculum->isForGradeSchool() || ! $curriculum->department) {
            return 0;
        }

        return DB::transaction(function () use ($curriculum) {
            $copied = 0;
            CurriculumSubject::query()
                ->whereNull('curriculum_id')
                ->whereHas('gradeLevel', fn ($q) => $q->where('department', $curriculum->department))
                ->orderBy('grade_level_id')->orderBy('sort_order')->orderBy('id')
                ->get()
                ->each(function (CurriculumSubject $row) use ($curriculum, &$copied) {
                    $line = $curriculum->subjects()->firstOrCreate(
                        ['grade_level_id' => $row->grade_level_id, 'subject_id' => $row->subject_id],
                        ['term_type' => $row->term_type, 'term' => $row->term, 'sort_order' => $row->sort_order],
                    );
                    $copied += $line->wasRecentlyCreated ? 1 : 0;
                });

            return $copied;
        });
    }

    /**
     * Delete a curriculum (soft delete, audited) that no student, enrollment or class schedule uses.
     *
     * @throws ValidationException when it is in use
     */
    public function delete(Curriculum $curriculum): void
    {
        $uses = array_filter([
            'student(s)' => $curriculum->students()->count(),
            'enrollment(s)' => Enrollment::query()->where('curriculum_id', $curriculum->id)->count(),
            'class schedule(s)' => ClassSchedule::query()->where('curriculum_id', $curriculum->id)->count(),
        ]);
        if ($uses !== []) {
            $list = collect($uses)->map(fn (int $count, string $what) => "{$count} {$what}")->implode(', ');
            throw ValidationException::withMessages(['curriculum' => "{$curriculum->code} is used by {$list}. Close it to new students instead."]);
        }

        $curriculum->delete();
    }
}
