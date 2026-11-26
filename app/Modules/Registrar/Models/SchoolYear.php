<?php

namespace App\Modules\Registrar\Models;

use App\Modules\Registrar\Policies\SetupPolicy;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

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

    /** Only one school year is current at a time. */
    public function makeCurrent(): void
    {
        DB::transaction(function () {
            static::query()->whereKeyNot($this->getKey())->update(['is_current' => false]);
            $this->update(['is_current' => true]);
        });
    }
}
