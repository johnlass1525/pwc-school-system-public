<?php

namespace App\Modules\HR\Models;

use Illuminate\Database\Eloquent\Model;

class FacultyEvaluationResponse extends Model
{
    protected $fillable = ['student_id', 'answers'];

    protected function casts(): array
    {
        return ['answers' => 'array'];
    }
}
