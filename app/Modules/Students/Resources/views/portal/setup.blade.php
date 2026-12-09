@extends('students::portal.layout')

@section('title', 'Set up your account')

@section('content')
    <main class="portal-card portal-login">
        <h1>Set up your account</h1>
        @if ($paused)
            <p class="portal-meta">The school has paused username and password setup for this account.</p>
        @elseif ($verified)
            @if ($errors->any())
                <p class="portal-error" role="alert">{{ $errors->first() }}</p>
            @endif
            <form method="post" action="{{ route('student-portal.complete-setup') }}">
                @csrf
                <div>
                    <label for="username">New username</label>
                    <input id="username" name="username" type="text" value="{{ old('username') }}" autocomplete="username" maxlength="40" required autofocus>
                </div>
                <div>
                    <label for="password">New password</label>
                    <input id="password" name="password" type="password" autocomplete="new-password" minlength="6" maxlength="64" required>
                    <p class="portal-meta">Use at least 6 characters.</p>
                </div>
                <button type="submit">Save and sign in</button>
            </form>
        @elseif ($needsSetupLink)
            <p class="portal-meta">Open the private setup link from the school in this browser to choose your new username and password.</p>
        @else
            <p class="portal-meta">Sign in with the latest temporary password from the school to choose your new username and password.</p>
        @endif
        <p><a href="{{ route('student-portal.login') }}">Back to sign in</a></p>
    </main>
@endsection
