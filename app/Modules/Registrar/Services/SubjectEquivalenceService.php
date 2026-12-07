<?php

namespace App\Modules\Registrar\Services;

use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Models\SubjectEquivalent;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Subject equivalents: passing one subject counts as passing the other (both directions), for prerequisites, the
 * curriculum checklist and the subjects still to take. For shiftees and students moved to a newer curriculum.
 */
class SubjectEquivalenceService
{
    /**
     * Set the subjects equivalent to $subject (replaces the current list). Each pair is stored both ways and audited.
     *
     * @param  array<int, int|string>  $equivalentIds
     *
     * @throws ValidationException
     */
    public function sync(Subject $subject, array $equivalentIds, ?string $notes = null): void
    {
        $ids = collect($equivalentIds)->map(fn ($id) => (int) $id)->unique()->values();
        if ($ids->contains($subject->id)) {
            throw ValidationException::withMessages(['equivalent_ids' => 'A subject can\'t be its own equivalent.']);
        }
        $notes = blank($notes) ? null : trim($notes);

        DB::transaction(function () use ($subject, $ids, $notes) {
            $current = SubjectEquivalent::query()->where('subject_id', $subject->id)->pluck('equivalent_subject_id');

            foreach ($current->diff($ids) as $removed) {
                SubjectEquivalent::query()
                    ->where(fn ($q) => $q->where('subject_id', $subject->id)->where('equivalent_subject_id', $removed))
                    ->orWhere(fn ($q) => $q->where('subject_id', $removed)->where('equivalent_subject_id', $subject->id))
                    ->get()->each->delete(); // audited
            }

            foreach ($ids as $id) {
                SubjectEquivalent::query()->updateOrCreate(['subject_id' => $subject->id, 'equivalent_subject_id' => $id], ['notes' => $notes]);
                SubjectEquivalent::query()->updateOrCreate(['subject_id' => $id, 'equivalent_subject_id' => $subject->id], ['notes' => $notes]);
            }
        });
    }
}
