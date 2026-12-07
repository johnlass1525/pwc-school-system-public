@extends('hr::evaluation.layout')

@section('title', 'Student evaluation sign-in')

@section('content')
    <div class="panel compact">
        <h1>Student evaluation</h1>
        <p class="muted">Enter your PWC student number to see your available evaluations.</p>
        <form method="post" action="{{ route('student-evaluation.sign-in') }}">
            @csrf
            <label class="label" for="student_no">Student number</label>
            <input id="student_no" type="text" name="student_no" maxlength="20" required autofocus autocomplete="username"
                value="{{ is_string(old('student_no')) ? old('student_no') : '' }}" @error('student_no') aria-describedby="student-error" aria-invalid="true" @enderror>
            @error('student_no')
                <p id="student-error" class="error" role="alert">{{ $message }}</p>
            @enderror
            <button class="login-button" type="submit">Sign in</button>
        </form>
        <a href="{{ route('filament.admin.auth.login') }}">Staff sign-in</a>
    </div>
@endsection
