<?php

namespace App\Modules\Registrar\Services;

use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\CurriculumSubject;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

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
                'program_id' => $source->program_id,
                'major' => $source->major,
                'class_schedule' => $source->class_schedule,
                'is_active' => true,
                'notes' => $data['notes'] ?? "Copied from {$source->code}.",
            ]);

            $source->subjects()->with(['prerequisites', 'options'])->get()->each(function (CurriculumSubject $row) use ($copy) {
                $new = $copy->subjects()->create($row->only(['grade_level_id', 'term_type', 'term', 'subject_id', 'sort_order']));
                $new->prerequisites()->sync($row->prerequisites->pluck('id'));
                $new->options()->sync($row->options->pluck('id'));
            });

            if ($closeSource) {
                $source->update(['is_active' => false]);
            }

            return $copy;
        });
    }
}
