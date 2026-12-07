<?php

namespace App\Modules\HR\Services;

use App\Modules\HR\Enums\CivilStatus;
use App\Modules\HR\Enums\EmploymentStatus;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\EmployeeDropdownOption;
use App\Modules\Students\Enums\Sex;
use BackedEnum;
use Filament\Support\Contracts\HasLabel;
use Illuminate\Validation\ValidationException;

class EmployeeDropdownOptions
{
    private const CODED_FIELDS = [
        'sex', 'civil_status', 'employment_type', 'employment_status',
        'father_is_living', 'mother_is_living', 'blood_type',
    ];

    private const OPTION_PREFIX = 'option:';

    private const BLOOD_TYPES = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];

    /** @return array<int|string, string> */
    public static function standardOptions(string $field): array
    {
        return match ($field) {
            'sex' => self::enumOptions(Sex::cases()),
            'civil_status' => self::enumOptions(CivilStatus::cases()),
            'employment_status' => self::enumOptions(EmploymentStatus::active()),
            'employment_type' => ['full_time' => 'Full-time', 'part_time' => 'Part-time'],
            'father_is_living', 'mother_is_living' => [1 => 'Living', 0 => 'Deceased'],
            'blood_type' => array_combine(self::BLOOD_TYPES, self::BLOOD_TYPES),
            default => [],
        };
    }

    private static function enumOptions(array $cases): array
    {
        return collect($cases)->mapWithKeys(fn (BackedEnum&HasLabel $status): array => [$status->value => $status->getLabel()])->all();
    }

    public static function label(Employee $employee, string $field): ?string
    {
        $value = $employee->getAttribute($field);

        return $employee->dropdownSelection($field)['name'] ?? match (true) {
            $value instanceof HasLabel => $value->getLabel(),
            $value === null => null,
            default => self::standardOptions($field)[is_bool($value) ? (int) $value : $value] ?? (string) $value,
        };
    }

    public static function group(string $field): string
    {
        return match ($field) {
            'father_is_living', 'mother_is_living' => 'parent_status',
            default => $field,
        };
    }

    /** @param  array<int, string>  $defaults */
    public static function choices(string $field, array $defaults = []): array
    {
        $standard = self::standardOptions($field);
        $saved = EmployeeDropdownOption::query()->where('field', self::group($field))->orderBy('name');

        if ($standard !== []) {
            $labels = $saved->whereIn('value', array_map(strval(...), array_keys($standard)))->pluck('name', 'id')
                ->mapWithKeys(fn (string $name, int $id): array => [self::OPTION_PREFIX.$id => $name]);

            return $standard + $labels->all();
        }

        $existing = Employee::withTrashed()->whereNotNull($field)->distinct()->pluck($field);

        return $existing->merge($defaults)->merge($saved->pluck('name'))->filter(fn (string $name): bool => filled($name))
            ->uniqueStrict()->sort(SORT_NATURAL | SORT_FLAG_CASE)
            ->mapWithKeys(fn (string $name): array => [$name => $name])->all();
    }

    public static function create(string $field, string $name, ?string $value = null): string
    {
        $option = EmployeeDropdownOption::query()->firstOrCreate([
            'field' => self::group($field),
            'name' => $name,
        ], ['value' => $value]);

        return $option->value === null ? $option->name : self::OPTION_PREFIX.$option->id;
    }

    public static function fillLabels(Employee $employee, array $data): array
    {
        foreach (self::CODED_FIELDS as $field) {
            $selection = $employee->dropdownSelection($field);

            if ($selection !== null) {
                $data[$field] = self::OPTION_PREFIX.$selection['id'];
            } elseif (is_bool($data[$field] ?? null)) {
                $data[$field] = (string) (int) $data[$field];
            }
        }

        unset($data['dropdown_labels']);

        return $data;
    }

    public static function resolveLabels(array $data, ?Employee $employee = null): array
    {
        $labels = $employee?->dropdown_labels ?? [];

        foreach (self::CODED_FIELDS as $field) {
            if (! array_key_exists($field, $data)) {
                continue;
            }

            unset($labels[$field]);
            $selection = $data[$field];

            if (! is_string($selection) || ! str_starts_with($selection, self::OPTION_PREFIX)) {
                continue;
            }

            $option = EmployeeDropdownOption::query()->where('field', self::group($field))
                ->find(substr($selection, strlen(self::OPTION_PREFIX)));

            if ($option?->value === null || ! array_key_exists($option->value, self::standardOptions($field))) {
                throw ValidationException::withMessages([$field => 'Select an available option.']);
            }

            $data[$field] = $option->value;
            $labels[$field] = ['id' => $option->id, 'name' => $option->name, 'value' => $option->value];
        }

        return [...$data, 'dropdown_labels' => $labels ?: null];
    }
}
