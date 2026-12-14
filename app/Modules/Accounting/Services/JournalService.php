<?php

namespace App\Modules\Accounting\Services;

use App\Models\User;
use App\Modules\Accounting\Models\ChartAccount;
use App\Modules\Accounting\Models\JournalEntry;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Posts general journal entries: numbered JE-YYYY-NNNNNN by the entry date's year, debits equal to credits, at least
 * two lines, active accounts only. Posted entries are never changed; reverse() posts the opposite entry.
 */
class JournalService
{
    /**
     * @param  array{entry_date: string, description: string, kind?: string, source_type?: ?string, source_id?: ?int, reference?: ?string, reverses_id?: ?int}  $header
     * @param  array<int, array{chart_account_id: int, debit?: mixed, credit?: mixed, memo?: ?string, student_id?: ?int}>  $lines
     */
    public function post(array $header, array $lines, ?User $by = null): JournalEntry
    {
        $lines = collect($lines)
            ->map(fn (array $l) => [
                'chart_account_id' => (int) $l['chart_account_id'],
                'debit' => round((float) ($l['debit'] ?? 0), 2),
                'credit' => round((float) ($l['credit'] ?? 0), 2),
                'memo' => filled($l['memo'] ?? null) ? trim((string) $l['memo']) : null,
                'student_id' => $l['student_id'] ?? null,
            ])
            ->filter(fn (array $l) => $l['debit'] != 0 || $l['credit'] != 0)
            ->values();

        $errors = [];
        if (trim((string) ($header['description'] ?? '')) === '') {
            $errors['description'] = 'Enter the entry description.';
        }
        if ($lines->count() < 2) {
            $errors['lines'] = 'An entry needs at least two lines.';
        }
        if ($lines->contains(fn (array $l) => $l['debit'] < 0 || $l['credit'] < 0 || ($l['debit'] > 0 && $l['credit'] > 0))) {
            $errors['lines'] = 'Each line is either a debit or a credit, above zero.';
        }
        $debits = round($lines->sum('debit'), 2);
        $credits = round($lines->sum('credit'), 2);
        if ($debits !== $credits) {
            $errors['lines'] = sprintf('Debits (%s) and credits (%s) must be equal.', number_format($debits, 2), number_format($credits, 2));
        }
        $accounts = ChartAccount::query()->whereIn('id', $lines->pluck('chart_account_id'))->get()->keyBy('id');
        if ($lines->contains(fn (array $l) => ! $accounts->has($l['chart_account_id']))) {
            $errors['lines'] = 'Choose an account on every line.';
        } elseif (($header['kind'] ?? 'manual') === 'manual' && $accounts->contains(fn (ChartAccount $a) => ! $a->is_active)) {
            $errors['lines'] = 'Inactive accounts can\'t be used.';
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return DB::transaction(function () use ($header, $lines, $debits, $by) {
            $entry = JournalEntry::query()->create([
                'entry_no' => $this->nextNo((string) $header['entry_date']),
                'entry_date' => $header['entry_date'],
                'description' => trim((string) $header['description']),
                'kind' => $header['kind'] ?? 'manual',
                'source_type' => $header['source_type'] ?? null,
                'source_id' => $header['source_id'] ?? null,
                'reference' => $header['reference'] ?? null,
                'reverses_id' => $header['reverses_id'] ?? null,
                'total' => $debits,
                'posted_by' => ($by ?? auth()->user())?->id,
            ]);
            $entry->lines()->createMany($lines->all());

            return $entry->load('lines');
        });
    }

    /** Posts the opposite of an entry (debits and credits swapped) and marks it reversed. */
    public function reverse(JournalEntry $entry, string $date, string $reason, ?User $by = null): JournalEntry
    {
        if ($entry->isReversed()) {
            throw ValidationException::withMessages(['reason' => "{$entry->entry_no} is already reversed."]);
        }
        if ($entry->kind === 'reversal') {
            throw ValidationException::withMessages(['reason' => 'A reversal can\'t be reversed; post a new entry instead.']);
        }
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Give the reason for the reversal.']);
        }

        return DB::transaction(function () use ($entry, $date, $reason, $by) {
            $reversal = $this->post([
                'entry_date' => $date,
                'description' => "Reversal of {$entry->entry_no}: ".trim($reason),
                'kind' => 'reversal',
                'source_type' => $entry->source_type,
                'source_id' => $entry->source_id,
                'reference' => $entry->reference,
                'reverses_id' => $entry->id,
            ], $entry->lines->map(fn ($l) => [
                'chart_account_id' => $l->chart_account_id, 'debit' => $l->credit, 'credit' => $l->debit,
                'memo' => $l->memo, 'student_id' => $l->student_id,
            ])->all(), $by);
            $entry->update(['reversed_by_id' => $reversal->id]);

            return $reversal;
        });
    }

    public function nextNo(string $date): string
    {
        $year = substr($date, 0, 4);
        $last = JournalEntry::withTrashed()->where('entry_no', 'like', "JE-{$year}-%")->lockForUpdate()->max('entry_no');

        return sprintf('JE-%s-%06d', $year, $last ? ((int) substr($last, -6)) + 1 : 1);
    }
}
