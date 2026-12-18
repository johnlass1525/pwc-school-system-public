<?php

namespace App\Modules\Accounts\Services;

use App\Models\User;
use App\Modules\Accounts\Enums\ParameterScreen;
use App\Modules\Accounts\Models\SystemParameter;
use App\Modules\Students\Models\Student;
use Illuminate\Support\Facades\Schema;

final class SystemParameters
{
    /** @var array<string, array<string, mixed>>|null */
    private ?array $settings = null;

    private const CONFIG_KEYS = [
        'system-setting' => [
            'address' => 'school.address', 'contact' => 'school.contact', 'deped_school_id' => 'school.deped_school_id',
            'registrar_name' => 'school.registrar_name', 'principal_name' => 'school.principal_name',
        ],
        'enrollment-advising-rules' => [
            'block_requires_section' => 'curriculum.block_requires_section',
            'subjects_require_schedule' => 'curriculum.subjects_require_schedule',
        ],
        'other-system-setting' => [
            'paper' => 'school.paper', 'hours_per_lec_unit' => 'curriculum.hours_per_lec_unit', 'hours_per_lab_unit' => 'curriculum.hours_per_lab_unit',
        ],
    ];

    /** @return array<string, mixed> */
    public function get(ParameterScreen $screen): array
    {
        $this->settings ??= Schema::hasTable('system_parameters')
            ? SystemParameter::query()->get(['screen', 'settings'])->pluck('settings', 'screen')->all() : [];

        return $this->settings[$screen->value] ?? [];
    }

    /** @return array<string, mixed> */
    public function formData(ParameterScreen $screen): array
    {
        $defaults = array_map(fn (string $key): mixed => config($key), self::CONFIG_KEYS[$screen->value] ?? []);
        if ($screen === ParameterScreen::Security) {
            $defaults = ['employees_enabled' => true, 'assistants_enabled' => true, 'security_maintenance_enabled' => true];
        }

        return array_replace($defaults, $this->get($screen));
    }

    public function save(ParameterScreen $screen, array $settings): void
    {
        SystemParameter::query()->updateOrCreate(['screen' => $screen->value], ['settings' => $settings]);
        $this->settings = null;
    }

    /** @return array<string, mixed> */
    public function configuration(): array
    {
        $overrides = [];
        foreach (self::CONFIG_KEYS as $screen => $keys) {
            foreach ($this->get(ParameterScreen::from($screen)) as $field => $value) {
                if (isset($keys[$field])) {
                    $overrides[$keys[$field]] = $value ?? '';
                }
            }
        }

        return $overrides;
    }

    public function curriculumLocked(int|string|null $id): bool
    {
        return $this->includesId(ParameterScreen::Curriculum, $id);
    }

    public function feesLocked(int|string|null $schoolYear): bool
    {
        return $this->includesId(ParameterScreen::Fees, $schoolYear);
    }

    public function birthdayMessage(User|Student|null $account): ?string
    {
        $message = $this->get(ParameterScreen::Birthday)['message'] ?? null;
        if ($account === null || blank($message)) {
            return null;
        }

        $birthdate = $account instanceof User ? $account->employee?->birthdate : $account->birthdate;
        $name = $account instanceof User ? $account->name : $account->first_name;

        return $birthdate?->format('m-d') === today()->format('m-d') ? str_replace('{name}', $name, $message) : null;
    }

    private function includesId(ParameterScreen $screen, int|string|null $id): bool
    {
        return $id !== null && in_array((int) $id, array_map('intval', $this->get($screen)['locked_ids'] ?? []), true);
    }
}
