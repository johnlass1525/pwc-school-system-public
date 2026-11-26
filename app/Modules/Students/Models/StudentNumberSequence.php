<?php

namespace App\Modules\Students\Models;

use Illuminate\Database\Eloquent\Model;

class StudentNumberSequence extends Model
{
    protected $fillable = ['year', 'last_number'];
}
