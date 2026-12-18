@extends('hr::evaluation.layout')

@section('title', 'Your evaluations')

@section('navigation')
    @if ($fromPortal ?? false)
        <a class="button quiet" href="{{ route('student-portal.home') }}">Back to Student Portal</a>
    @else
        <form method="post" action="{{ route('student-evaluation.logout') }}">
            @csrf
            <button type="submit" class="quiet">Sign out</button>
        </form>
    @endif
@endsection

@section('content')
    <h1>Your evaluations</h1>
    @if (session('status'))
        <p class="status" role="status">{{ session('status') }}</p>
    @endif

    <div class="cards">
        @forelse ($evaluations as $evaluation)
            <article class="panel">
                <h2>{{ $evaluation->title }}</h2>
                <p>{{ $evaluation->subject->code }} · {{ $evaluation->section->name }}<br>{{ $evaluation->instructor->full_name }}</p>
                <p class="class-meta">Closes {{ $evaluation->closes_on->format('M j, Y') }}</p>
                @if ($evaluation->submitted)
                    <span class="status">Submitted</span>
                @else
                    <a class="button" href="{{ route('student-evaluation.show', $evaluation) }}">Start evaluation</a>
                @endif
            </article>
        @empty
            <div class="panel">You have no open evaluations for your classes.</div>
        @endforelse
    </div>
@endsection
