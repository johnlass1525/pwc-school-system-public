@extends('students::portal.auth-layout')

@section('heading', 'Set up your account')

@section('content')
    @if ($paused)
        <p class="portal-meta">The school has paused username and password setup for this account.</p>
    @elseif ($verified)
        @if ($errors->any())
            <p class="portal-error" role="alert">{{ $errors->first() }}</p>
        @endif
        <form class="pwc-student-auth-form" method="post" action="{{ route('student-portal.complete-setup') }}">
            @csrf
            <div>
                <label for="username">New username</label>
                <x-filament::input.wrapper>
                    <x-filament::input id="username" name="username" type="text" value="{{ old('username') }}" autocomplete="username" maxlength="40" required autofocus />
                </x-filament::input.wrapper>
            </div>
            <div>
                <label for="password">New password</label>
                <x-filament::input.wrapper>
                    <x-filament::input id="password" name="password" type="password" autocomplete="new-password" minlength="6" maxlength="64" required />
                </x-filament::input.wrapper>
                <p class="portal-meta">Use at least 6 characters.</p>
            </div>
            <x-filament::button type="submit">Save and sign in</x-filament::button>
        </form>
    @elseif ($needsSetupLink)
        <p class="portal-meta">Open the private setup link from the school in this browser to choose your new username and password.</p>
    @else
        <p class="portal-meta">Sign in with the latest temporary password from the school to choose your new username and password.</p>
    @endif
    <p><a class="portal-sign-in-link" href="{{ route('student-portal.login') }}">Back to sign in</a></p>
@endsection
