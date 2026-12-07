<?php

namespace App\Modules\HR\Models;

use Illuminate\Database\Eloquent\Model;

class EmployeeDropdownOption extends Model
{
    protected $fillable = ['field', 'name', 'value'];
}
