@php($registrarMessages = \App\Modules\Registrar\Models\RegistrarMessage::query()->forStudent($student)->get())
@if ($registrarMessages->isNotEmpty())
    <x-filament::section heading="Messages from the Registrar" style="margin-bottom: 1rem;">
        @foreach ($registrarMessages as $message)
            <div class="pwc-registrar-message" style="{{ $loop->last ? '' : 'margin-bottom: .75rem;' }}">
                <strong>{{ $message->title }}</strong>
                <div style="font-size: .875rem; white-space: pre-line;">{{ $message->body }}</div>
            </div>
        @endforeach
    </x-filament::section>
@endif
