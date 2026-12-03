<?php

namespace App\Modules\Registrar\Models;

use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Policies\SetupPolicy;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

#[UsePolicy(SetupPolicy::class)]
class SchoolYear extends Model
{
    protected $fillable = ['name', 'starts_on', 'ends_on', 'is_current'];

    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'is_current' => 'boolean',
        ];
    }

    public function terms(): HasMany
    {
        return $this->hasMany(Term::class);
    }

    public function sections(): HasMany
    {
        return $this->hasMany(Section::class);
    }

    public static function current(): ?self
    {
        return static::query()->where('is_current', true)->first();
    }

    /**
     * Only one school year and one semester are current at a time; they are set together on School years. The
     * semester must belong to this school year (default: its 1st Semester).
     */
    public function makeCurrent(?Term $semester = null): void
    {
        $semester ??= $this->terms()->where('type', '!=', TermType::FullYear)->get()
            ->sortBy(fn (Term $t) => array_search($t->type, TermType::cases(), true))->first();
        if ($semester && $semester->school_year_id !== $this->getKey()) {
            throw ValidationException::withMessages(['term_id' => 'Choose a semester of this school year.']);
        }

        DB::transaction(function () use ($semester) {
            static::query()->whereKeyNot($this->getKey())->update(['is_current' => false]);
            $this->update(['is_current' => true]);
            Term::query()->where('is_current', true)->when($semester, fn ($q) => $q->whereKeyNot($semester->getKey()))
                ->update(['is_current' => false]);
            $semester?->update(['is_current' => true]);
        });
    }
}
