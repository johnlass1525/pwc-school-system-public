@extends('students::portal.layout')

@section('title', 'Sign in')

@section('content')
    <main class="portal-card portal-login">
        <h1>Student sign in</h1>
        @if ($errors->any())
            <p class="portal-error" role="alert">{{ $errors->first() }}</p>
        @endif
        <form method="post" action="{{ route('student-portal.authenticate') }}">
            @csrf
            <div>
                <label for="username">Username</label>
                <input id="username" name="username" value="{{ old('username') }}" type="text" autocomplete="username" required autofocus>
            </div>
            <div>
                <label for="password">Password</label>
                <input id="password" name="password" type="password" autocomplete="current-password" required>
            </div>
            <button type="submit">Sign in</button>
        </form>
        <p class="portal-meta">For your first sign-in, open your private setup link and use your student ID in both fields.</p>
        <p class="portal-meta">After a password reset, use your current username and the temporary password from the school. Six-digit temporary passwords expire in one hour.</p>
    </main>
@endsection
