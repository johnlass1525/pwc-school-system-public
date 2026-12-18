<?php

namespace App\Modules\HR\Services;

use App\Models\User;
use App\Modules\HR\Models\BiometricPunch;
use App\Modules\HR\Models\SecurityMaintenancePerson;
use App\Modules\HR\Models\SecurityPunchAdjustment;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SecurityMaintenancePunchService
{
    /** @return Collection<int, array{key: string, time: CarbonImmutable, direction: string, source: string, reason: ?string}> */
    public function effectivePunches(SecurityMaintenancePerson $person, CarbonImmutable $from, CarbonImmutable $through): Collection
    {
        $raw = collect(['legacy', 'kiosk'])->flatMap(fn (string $source): array => $this->rawQuery($person, $source)
            ->whereBetween('punched_at', [$from, $through])->get()
            ->map(fn (object $row): array => $this->entry($source.':'.$row->id, $row->punched_at, $row->direction, $source))
            ->all())->keyBy('key');

        $adjustments = SecurityPunchAdjustment::query()->where('personnel_id', $person->id)->where(function ($query) use ($raw, $from, $through): void {
            $query->whereBetween('punched_at', [$from, $through]);
            foreach (['legacy', 'kiosk'] as $source) {
                $ids = $raw->where('source', $source)->keys()->map(fn (string $key): int => (int) explode(':', $key)[1]);
                $query->orWhere(fn ($match) => $match->where('source', $source)->whereIn('source_id', $ids));
            }
        })->get();

        foreach ($adjustments as $adjustment) {
            $key = $adjustment->source === null ? 'manual:'.$adjustment->id : $adjustment->source.':'.$adjustment->source_id;
            $raw->forget($key);
            if (! $adjustment->is_void && $adjustment->punched_at->betweenIncluded($from, $through)) {
                $raw->put($key, $this->entry($key, $adjustment->punched_at->toDateTimeString(),
                    $adjustment->direction, 'adjusted', $adjustment->reason));
            }
        }

        return $raw->sortBy([['time', 'asc'], ['direction', 'asc'], ['key', 'asc']])->values();
    }

    public function adjust(SecurityMaintenancePerson $person, User $actor, array $data, ?string $key = null, bool $void = false): void
    {
        DB::transaction(function () use ($person, $actor, $data, $key, $void): void {
            $person->newQuery()->withTrashed()->lockForUpdate()->findOrFail($person->id);
            $adjustment = new SecurityPunchAdjustment(['personnel_id' => $person->id]);

            if ($key !== null) {
                [$source, $id] = explode(':', $key, 2);
                $id = (int) $id;
                if ($source === 'manual') {
                    $adjustment = SecurityPunchAdjustment::query()->where('personnel_id', $person->id)
                        ->whereNull('source')->whereKey($id)->firstOrFail();
                } else {
                    $original = $this->rawQuery($person, $source)->where($source === 'legacy' ? 'legacy_id' : 'id', $id)->first();
                    abort_unless($original !== null, 404);
                    $adjustment = SecurityPunchAdjustment::query()->firstOrNew(
                        ['personnel_id' => $person->id, 'source' => $source, 'source_id' => $id],
                        ['punched_at' => $original->punched_at, 'direction' => $original->direction],
                    );
                }
            }

            if (blank($data['reason'] ?? null)) {
                throw ValidationException::withMessages(['reason' => 'Enter a reason for this adjustment.']);
            }

            $adjustment->fill([
                ...($void ? [] : ['punched_at' => $data['punched_at'], 'direction' => $data['direction']]),
                'reason' => trim($data['reason']),
                'updated_by' => $actor->id,
                'is_void' => $void,
            ])->save();
        }, attempts: 3);
    }

    private function rawQuery(SecurityMaintenancePerson $person, string $source): Builder
    {
        return match ($source) {
            'legacy' => DB::table(SecurityMaintenanceImportService::PUNCH_TABLE)
                ->where('security_maintenance_id', $person->id)->selectRaw('legacy_id as id, punched_at, direction'),
            'kiosk' => BiometricPunch::query()->whereHas('enrollment', fn ($query) => $query->where('security_maintenance_id', $person->id))
                ->select('id', 'punched_at', 'direction')->toBase(),
            default => abort(404),
        };
    }

    /** @return array{key: string, time: CarbonImmutable, direction: string, source: string, reason: ?string} */
    private function entry(string $key, string $time, string $direction, string $source, ?string $reason = null): array
    {
        return ['key' => $key, 'time' => CarbonImmutable::parse($time), 'direction' => $direction, 'source' => $source, 'reason' => $reason];
    }
}
