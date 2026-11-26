<?php

namespace App\Modules\Registrar\Models;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Policies\SetupPolicy;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[UsePolicy(SetupPolicy::class)]
class GradeLevel extends Model
{
    protected $fillable = ['code', 'name', 'department', 'sort_order'];

    protected function casts(): array
    {
        return ['department' => Department::class];
    }

    public function curriculumSubjects(): HasMany
    {
        return $this->hasMany(CurriculumSubject::class);
    }

    public function sections(): HasMany
    {
        return $this->hasMany(Section::class);
    }
}
