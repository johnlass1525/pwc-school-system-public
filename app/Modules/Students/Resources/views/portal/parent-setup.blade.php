@extends('students::portal.auth-layout')

@section('heading', 'Set your Parent Portal password')

@section('content')
    <p class="portal-meta">Username: <strong>{{ $guardian->portal_username }}</strong></p>
    @if ($errors->any())
        <p class="portal-error" role="alert">{{ $errors->first() }}</p>
    @endif
    <form class="pwc-student-auth-form" method="post" action="{{ route('parent-portal.complete-setup') }}">
        @csrf
        <div>
            <label for="password">New password</label>
            <x-filament::input.wrapper>
                <x-filament::input id="password" name="password" type="password" autocomplete="new-password" minlength="10" required autofocus />
            </x-filament::input.wrapper>
            <p class="portal-meta">Use at least 10 characters.</p>
        </div>
        <div>
            <label for="password-confirmation">Confirm password</label>
            <x-filament::input.wrapper>
                <x-filament::input id="password-confirmation" name="password_confirmation" type="password" autocomplete="new-password" required />
            </x-filament::input.wrapper>
        </div>
        <x-filament::button type="submit">Set password and sign in</x-filament::button>
    </form>
@endsection
