<?php

namespace App\Modules\HR\Models;

use App\Modules\HR\Policies\FacultyQuestionnairePolicy;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

#[UsePolicy(FacultyQuestionnairePolicy::class)]
class FacultyQuestionnaire extends Model implements AuditableContract
{
    use Auditable;

    protected $fillable = ['title', 'instructions', 'groups', 'locked_at'];

    protected function casts(): array
    {
        return ['groups' => 'array', 'locked_at' => 'datetime'];
    }

    public function scopeLocked(Builder $query): Builder
    {
        return $query->whereNotNull('locked_at');
    }

    public function isLocked(): bool
    {
        return $this->locked_at !== null;
    }

    public function questionCount(): int
    {
        return array_sum(array_map('count', array_column($this->groups, 'questions')));
    }

    /** @return array{title: string, instructions: ?string, ratings: array<int, string>, groups: list<array{title: string, questions: array<int, array{text: string, type: string, required: bool}>}>} */
    public function definition(): array
    {
        $hasRatings = collect($this->groups)->contains(
            fn (array $group): bool => in_array('rating', array_column($group['questions'], 'type'), true),
        );

        return [
            'title' => $this->title,
            'instructions' => $this->instructions,
            'ratings' => $hasRatings ? config('faculty-questionnaires.1.ratings') : [],
            'groups' => $this->groups,
        ];
    }
}
