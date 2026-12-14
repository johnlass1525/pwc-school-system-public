@extends('students::portal.auth-layout')

@php($isParentPortal = $isParentPortal ?? false)

@section('heading', $isParentPortal ? 'Parent sign in' : 'Student sign in')

@section('content')
    @if ($errors->any())
        <p class="portal-error" role="alert">{{ $errors->first() }}</p>
    @endif
    <form class="pwc-student-auth-form" method="post" action="{{ route($isParentPortal ? 'parent-portal.authenticate' : 'student-portal.authenticate') }}">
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
    @if ($isParentPortal)
        <p class="portal-meta">For your first sign-in or after a reset, use the temporary username and password from the school. You’ll then choose your own login details.</p>
    @else
        <p class="portal-meta">For your first sign-in, open your private setup link and use your student ID in both fields. After a password reset, use your current username and the temporary password from the school.</p>
    @endif
@endsection
