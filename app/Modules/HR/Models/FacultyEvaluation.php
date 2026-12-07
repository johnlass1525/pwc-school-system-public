<?php

namespace App\Modules\HR\Models;

use App\Modules\HR\Policies\FacultyEvaluationPolicy;
use App\Modules\Registrar\Enums\SubjectTerm;
use App\Modules\Registrar\Models\Section;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Models\Term;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

#[UsePolicy(FacultyEvaluationPolicy::class)]
class FacultyEvaluation extends Model implements AuditableContract
{
    use Auditable, SoftDeletes;

    public const QUESTIONNAIRE_VERSION = 1;

    protected $fillable = [
        'title', 'term_id', 'section_id', 'subject_id', 'instructor_id', 'subject_term',
        'faculty_questionnaire_id', 'questionnaire_version', 'opens_on', 'closes_on', 'is_published',
    ];

    protected function casts(): array
    {
        return [
            'subject_term' => SubjectTerm::class,
            'opens_on' => 'date',
            'closes_on' => 'date',
            'is_published' => 'boolean',
        ];
    }

    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class)->withTrashed();
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class)->withTrashed();
    }

    public function instructor(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'instructor_id')->withTrashed();
    }

    public function responses(): HasMany
    {
        return $this->hasMany(FacultyEvaluationResponse::class);
    }

    public function facultyQuestionnaire(): BelongsTo
    {
        return $this->belongsTo(FacultyQuestionnaire::class);
    }

    public function scopeOpen(Builder $query): Builder
    {
        $date = today()->toDateString();

        return $query->where('is_published', true)->whereDate('opens_on', '<=', $date)->whereDate('closes_on', '>=', $date);
    }

    public function availability(): string
    {
        return match (true) {
            $this->trashed() => 'Archived',
            ! $this->is_published => 'Unpublished',
            $this->opens_on->isAfter(today()) => 'Scheduled',
            $this->closes_on->isBefore(today()) => 'Closed',
            default => 'Open',
        };
    }

    /** @return array{title: string, instructions: ?string, ratings: array<int, string>, groups: list<array{title: string, questions: array<int, array{text: string, type: string, required: bool}>}>} */
    public function questionnaire(): array
    {
        return $this->facultyQuestionnaire?->definition() ?? config('faculty-questionnaires.'.$this->questionnaire_version);
    }
}
