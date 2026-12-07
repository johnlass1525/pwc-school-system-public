@extends('hr::evaluation.layout')

@section('title', 'Evaluation scores')
@section('body-class', 'evaluation-report')

@section('navigation')
    <button class="quiet" type="button" onclick="window.print()">Print scores</button>
@endsection

@section('content')
    <header class="panel">
        <h1>Evaluation scores</h1>
        <h2>{{ $evaluation->title }}</h2>
        <p>{{ $evaluation->instructor->full_name }} · {{ $evaluation->subject->code }} {{ $evaluation->subject->name }} · {{ $evaluation->section->name }}</p>
        <p class="class-meta">{{ $evaluation->term->name }}{{ $evaluation->subject_term ? ' · '.$evaluation->subject_term->getLabel() : '' }} · {{ $evaluation->opens_on->format('M j, Y') }} through {{ $evaluation->closes_on->format('M j, Y') }}</p>
        <p><strong>{{ $responseCount }}</strong> {{ Str::plural('submission', $responseCount) }}
            @if ($average !== null)
                · Overall average <strong>{{ number_format($average, 2) }} / 5</strong>
            @endif
        </p>
    </header>
    @if ($responseCount === 0)
        <p class="panel">No responses have been submitted.</p>
    @else
        @foreach ($questionnaire['groups'] as $group)
            <section class="panel report-group">
                <h2 class="report-heading">{{ $group['title'] }}</h2>
                <ul class="questions">
                    @foreach ($group['questions'] as $id => $question)
                        <li class="question">
                            @if ($question['type'] === 'rating')
                                <div class="score">
                                    <span>{{ $question['text'] }}</span>
                                    <strong>{{ isset($scores[$id]) ? number_format($scores[$id], 2).' / 5' : '—' }}</strong>
                                </div>
                            @else
                                <h3>{{ $question['text'] }}</h3>
                                <ul>
                                    @forelse ($comments[$id] ?? [] as $comment)
                                        <li class="comment">{{ $comment }}</li>
                                    @empty
                                        <li class="muted">No comments</li>
                                    @endforelse
                                </ul>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endforeach
    @endif
@endsection
