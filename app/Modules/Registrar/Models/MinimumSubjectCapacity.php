<?php

namespace App\Modules\Registrar\Models;

use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

class MinimumSubjectCapacity extends Model implements AuditableContract
{
    use Auditable;

    protected $fillable = ['term_id', 'section_id', 'subject_id', 'minimum_students'];
}
