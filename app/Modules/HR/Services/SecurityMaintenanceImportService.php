<?php

namespace App\Modules\HR\Services;

use App\Modules\HR\Enums\SecurityMaintenanceType;
use App\Modules\HR\Models\SecurityMaintenancePerson;
use App\Modules\Students\Enums\Sex;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class SecurityMaintenanceImportService
{
    public const PUNCH_TABLE = 'legacy_security_maintenance_punches';

    /**
     * @param  array{gm_id: string, gm_name: string, gm_type: string, gm_gender: string, status: int|string, created_at: string}  $profile
     * @param  list<array{inout_id: int|string, inout_all: string, log_type: string}>  $punches
     * @return array{created: int, matched: int, conflicts: int, photos: int, punches: int, unclassified: int, skipped_punches: int}
     */
    public function import(array $profile, array $punches, string $photoDirectory, bool $dryRun): array
    {
        $result = ['created' => 0, 'matched' => 0, 'conflicts' => 0, 'photos' => 0, 'punches' => 0, 'unclassified' => 0, 'skipped_punches' => 0];
        $id = trim($profile['gm_id']);
        $name = array_map('trim', explode(',', $profile['gm_name'], 2));
        $type = SecurityMaintenanceType::tryFrom(strtolower(trim($profile['gm_type'])));
        $sex = Sex::tryFrom(strtolower(trim($profile['gm_gender'])));
        if ($id === '' || $type === null || $sex === null || count($name) !== 2 || in_array('', $name, true)) {
            return array_replace($result, ['conflicts' => 1]);
        }
        [$lastName, $firstName] = $name;

        $events = [];
        foreach ($punches as $punch) {
            $direction = strtolower(trim((string) $punch['log_type']));
            if (blank($punch['inout_all'])) {
                $result['skipped_punches']++;

                continue;
            }

            if (! in_array($direction, ['in', 'out'], true)) {
                $direction = 'unk';
                $result['unclassified']++;
            }

            $events[] = [
                'legacy_id' => (int) $punch['inout_id'],
                'punched_at' => CarbonImmutable::parse($punch['inout_all'], 'Asia/Manila')->tz(config('app.timezone'))->toDateTimeString(),
                'direction' => $direction,
            ];
        }

        return DB::transaction(function () use ($profile, $photoDirectory, $dryRun, $result, $id, $lastName, $firstName, $type, $sex, $events): array {
            $person = SecurityMaintenancePerson::withTrashed()->where('legacy_guard_id', $id)->lockForUpdate()->first();
            if ($person === null) {
                $person = SecurityMaintenancePerson::withTrashed()->where('personnel_no', $id)->lockForUpdate()->first();
                if ($person && ($person->legacy_guard_id !== null || $person->designation !== $type
                    || Str::lower($person->first_name) !== Str::lower($firstName) || Str::lower($person->last_name) !== Str::lower($lastName))) {
                    return array_replace($result, ['conflicts' => 1]);
                }
            }

            $result[$person ? 'matched' : 'created'] = 1;
            $result['punches'] = count($events);
            $photo = $person?->photo_path ? null : $this->photo($photoDirectory, $id);
            $result['photos'] = $photo === null ? 0 : 1;

            if ($dryRun) {
                return $result;
            }

            if ($person === null) {
                $person = SecurityMaintenancePerson::query()->create([
                    'personnel_no' => $id,
                    'first_name' => $firstName,
                    'last_name' => $lastName,
                    'sex' => $sex,
                    'designation' => $type,
                    'is_active' => (int) $profile['status'] === 1,
                    'date_hired' => substr($events === [] ? $profile['created_at'] : min(array_column($events, 'punched_at')), 0, 10),
                ]);
            }

            $person->forceFill(['legacy_guard_id' => $id]);
            if ($photo !== null) {
                [$file, $extension] = $photo;
                $path = 'security-maintenance-photos/rfid-'.hash('sha256', $id).'.'.$extension;
                if (! Storage::disk('public')->put($path, file_get_contents($file))) {
                    throw new \RuntimeException('The legacy photo could not be saved.');
                }
                $person->photo_path = $path;
            }
            $person->save();

            $table = DB::table(self::PUNCH_TABLE);
            $now = now()->toDateTimeString();
            foreach (array_chunk($events, 500) as $batch) {
                $existing = (clone $table)->whereIn('legacy_id', array_column($batch, 'legacy_id'))->get()->keyBy('legacy_id');
                $changes = [];
                foreach ($batch as $event) {
                    $record = $existing->get($event['legacy_id']);
                    $values = [...$event, 'security_maintenance_id' => $person->id];
                    if ($record === null || Arr::only((array) $record, array_keys($values)) != $values) {
                        $changes[] = [...$values, 'created_at' => $now, 'updated_at' => $now];
                    }
                }
                if ($changes !== []) {
                    $table->upsert($changes, ['legacy_id'], ['security_maintenance_id', 'punched_at', 'direction', 'updated_at']);
                }
            }

            return $result;
        }, attempts: 3);
    }

    /** @return array{string, string}|null */
    private function photo(string $directory, string $id): ?array
    {
        if (! preg_match('/^[A-Za-z0-9_-]+$/D', $id)) {
            return null;
        }

        foreach (['JPG', 'jpg', 'jpeg', 'png'] as $extension) {
            $file = $directory.DIRECTORY_SEPARATOR.$id.'.'.$extension;
            if (! is_file($file)) {
                continue;
            }
            $image = @getimagesize($file);
            $format = match ($image[2] ?? null) {
                IMAGETYPE_JPEG => 'jpg',
                IMAGETYPE_PNG => 'png',
                IMAGETYPE_BMP => 'bmp',
                default => null,
            };
            if ($format !== null) {
                return [$file, $format];
            }
        }

        return null;
    }
}
