<?php

namespace App\Modules\Registrar\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A school whose subjects are accredited (credited) here (Registrar > Subject Accreditation > Schools Accredited). */
class AccreditedSchool extends Model
{
    use SoftDeletes;

    /** @var array<string, string> */
    public const TYPES = ['elementary' => 'Elementary', 'secondary' => 'Secondary', 'senior_high' => 'Senior High', 'college' => 'College', 'other' => 'Other'];

    protected $fillable = ['name', 'address', 'school_type', 'accreditation', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
