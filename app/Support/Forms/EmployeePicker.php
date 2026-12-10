<?php

namespace App\Support\Forms;

use App\Modules\HR\Models\Employee;
use Filament\Forms\Components\Select;
use Illuminate\Database\Eloquent\Builder;

/**
 * "Approved by" / "Checked by" fields: search an active employee by employee ID or name instead of typing the name.
 * The field keeps the signatory as text, "<full name> (<position>)", so the stored records and printouts stay as they
 * are, and a name typed before this field existed still shows.
 *
 *     EmployeePicker::make('approved_by', 'Approved by')->required(),
 */
class EmployeePicker
{
    public static function make(string $field, string $label = 'Approved by'): Select
    {
        return Select::make($field)
            ->label($label)
            ->placeholder('Search by employee ID or name')
            ->searchable()
            ->getSearchResultsUsing(fn (string $search): array => self::search($search))
            ->getOptionLabelUsing(fn (mixed $value): ?string => filled($value) ? (string) $value : null);
    }

    /**
     * Active employees matching the search: the option value is the signatory text, the label adds the employee ID.
     *
     * @return array<string, string>
     */
    public static function search(string $search): array
    {
        $search = trim($search);

        return Employee::query()->active()->with('position')
            ->where(fn (Builder $q) => $q->where('employee_no', 'like', "%{$search}%")
                ->orWhere('last_name', 'like', "%{$search}%")
                ->orWhere('first_name', 'like', "%{$search}%"))
            ->orderBy('last_name')->orderBy('first_name')->limit(20)->get()
            ->mapWithKeys(fn (Employee $employee): array => [self::signatory($employee) => trim(($employee->employee_no ? "{$employee->employee_no} - " : '').self::signatory($employee))])
            ->all();
    }

    /** The text kept in the field: the employee's name and position. */
    public static function signatory(Employee $employee): string
    {
        $position = $employee->position?->title;

        return $position ? "{$employee->full_name} ({$position})" : $employee->full_name;
    }
}
