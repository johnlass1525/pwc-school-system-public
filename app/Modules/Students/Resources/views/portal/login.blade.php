@extends('students::portal.auth-layout')

@php($selectedAccount = old('account', $account))

@section('heading', 'Student/Parent sign in')

@section('content')
    @if ($errors->any())
        <p class="portal-error" role="alert">{{ $errors->first() }}</p>
    @endif
    <form class="pwc-student-auth-form" method="post" action="{{ route('student-portal.authenticate') }}">
        @csrf
        <div class="pwc-login-account">
            <label for="account">Sign in as</label>
            <x-filament::input.wrapper>
                <x-filament::input.select id="account" name="account" required>
                    <option value="student" @selected($selectedAccount !== 'parent')>Student</option>
                    <option value="parent" @selected($selectedAccount === 'parent')>Parent or guardian</option>
                </x-filament::input.select>
            </x-filament::input.wrapper>
        </div>
        <div>
            <label for="username">Username</label>
            <x-filament::input.wrapper>
                <x-filament::input id="username" name="username" value="{{ old('username') }}" type="text" autocomplete="username" required />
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
    <p class="portal-meta">Use the sign-in details from the school. Students with a private setup link should open it before signing in.</p>
@endsection
