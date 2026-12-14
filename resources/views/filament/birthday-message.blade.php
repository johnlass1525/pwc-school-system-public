@if ($birthdayMessage = app(\App\Modules\Accounts\Services\SystemParameters::class)->birthdayMessage($account ?? auth()->user()))
    <x-filament::section>
        <p>{{ $birthdayMessage }}</p>
    </x-filament::section>
@endif
