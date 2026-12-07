@extends('students::portal.layout')

@section('title', 'Set up your account')

@section('content')
    <main class="portal-card portal-login">
        <h1>Set up your account</h1>
        @if ($verified)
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
        @elseif ($reference)
            <p class="portal-meta">Show this reference to authorized school staff so they can approve this setup session.</p>
            <p><strong data-setup-reference="{{ $reference }}">{{ $reference }}</strong></p>
            <p><a href="{{ route('student-portal.setup') }}">Check approval</a></p>
        @else
            <p class="portal-meta">Open the private setup link from the school in this browser to choose your new username and password.</p>
        @endif
        <p><a href="{{ route('student-portal.login') }}">Back to sign in</a></p>
    </main>
@endsection
