{{-- Grade Sheets roster: the chosen period's grade, typed in place by the class's instructor and saved with Save. --}}
@php
    $record = $getRecord();
    $key = 'grades.'.$record->getKey();
@endphp
@if ($editable && $record->enrollment->status === \App\Modules\Registrar\Enums\EnrollmentStatus::Enrolled)
    <div class="fi-ta-text-item" style="min-width: 6rem;">
        <x-filament::input.wrapper :valid="! $errors->has($key)">
            <x-filament::input
                type="number"
                step="{{ $step }}"
                inputmode="decimal"
                wire:model="{{ $key }}"
                aria-label="Grade of {{ $record->enrollment->student->full_name }}"
                style="text-align: end;"
            />
        </x-filament::input.wrapper>
        @error($key)
            <p class="fi-fo-field-wrp-error-message" style="font-size: .75rem; color: var(--danger-600, #dc2626);">{{ $message }}</p>
        @enderror
    </div>
@else
    <div class="fi-ta-text-item" style="text-align: end;">
        {{ ($grade = $record->gradeFor($period)?->grade) !== null ? \App\Modules\Registrar\Services\GradingService::number((float) $grade) : '—' }}
    </div>
@endif
