<?php

namespace App\Modules\Registrar\Models;

use App\Modules\Registrar\Enums\Department;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/**
 * Grading rules of one department in one school year (School Years > Grading). Audited.
 *
 * @property array<int, array{key: string, label: string, weight: float}> $periods
 * @property array<int, array{min: float, grade: float}>|null $conversion
 */
class GradingSetup extends Model implements AuditableContract
{
    use Auditable;

    public const ENTRY_PERCENTAGE = 'percentage';

    public const ENTRY_POINTS = 'points';

    protected $fillable = ['school_year_id', 'department', 'periods', 'entry', 'passing', 'lowest', 'conversion'];

    protected function casts(): array
    {
        return [
            'department' => Department::class,
            'periods' => 'array',
            'conversion' => 'array',
            'passing' => 'decimal:2',
            'lowest' => 'decimal:2',
        ];
    }

    public function schoolYear(): BelongsTo
    {
        return $this->belongsTo(SchoolYear::class);
    }
}
