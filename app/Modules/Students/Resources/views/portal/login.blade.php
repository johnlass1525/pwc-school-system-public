@extends('students::portal.auth-layout')

@section('heading', 'Student sign in')

@section('content')
    @if ($errors->any())
        <p class="portal-error" role="alert">{{ $errors->first() }}</p>
    @endif
    <form class="pwc-student-auth-form" method="post" action="{{ route('student-portal.authenticate') }}">
        @csrf
        <div>
            <label for="username">Username</label>
            <x-filament::input.wrapper>
                <x-filament::input id="username" name="username" value="{{ old('username') }}" type="text" autocomplete="username" required autofocus />
            </x-filament::input.wrapper>
        </div>
        <div>
            <label for="password">Password</label>
            <x-filament::input.wrapper>
                <x-filament::input id="password" name="password" type="password" autocomplete="current-password" required />
            </x-filament::input.wrapper>
        </div>
        <x-filament::button type="submit">Sign in</x-filament::button>
    </form>
    <p class="portal-meta">For your first sign-in, open your private setup link and use your student ID in both fields. After a password reset, use your current username and the temporary password from the school.</p>
@endsection
