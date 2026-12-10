<?php

namespace App\Modules\HR\Models;

use App\Modules\HR\Policies\HrSetupPolicy;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

#[UsePolicy(HrSetupPolicy::class)]
class EmployeeEducationRecord extends Model implements AuditableContract
{
    use Auditable, SoftDeletes;

    protected $fillable = [
        'school_name', 'education_level', 'degree_program', 'major', 'year_started',
        'year_ended', 'year_graduated', 'honors_awards', 'remarks', 'school_address', 'graduated_on',
    ];

    protected function casts(): array
    {
        return ['year_started' => 'integer', 'year_ended' => 'integer', 'year_graduated' => 'integer', 'graduated_on' => 'date'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $record): void {
            if ($record->graduated_on !== null) {
                $record->year_graduated = $record->graduated_on->year;
            }
        });
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
