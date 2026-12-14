{{-- Every valid Message System message for the student (any target): shown at the top of the student portal after login. --}}
@php($registrarMessages = \App\Modules\Registrar\Models\RegistrarMessage::query()->forStudent($student)->get())
@if ($registrarMessages->isNotEmpty())
    <div role="alert" class="pwc-registrar-messages" style="margin-bottom: 1rem; padding: .85rem 1rem; border-radius: .75rem; border: 1px solid rgb(245 158 11 / .5); background: rgb(254 243 199 / .85); color: rgb(120 53 15);">
        <div style="display: flex; align-items: center; gap: .5rem; font-weight: 700;">
            <x-filament::icon icon="heroicon-o-bell-alert" style="width: 1.25rem; height: 1.25rem;" />
            Messages from the Registrar
        </div>
        <ol style="margin: .5rem 0 0 1.25rem; list-style: decimal; font-size: .9rem;">
            @foreach ($registrarMessages as $message)
                <li style="white-space: pre-line;">{{ $message->text() }}</li>
            @endforeach
        </ol>
    </div>
@endif
