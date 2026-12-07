@extends('hr::evaluation.layout')

@section('title', $evaluation->title)

@section('navigation')
    <a class="button quiet" href="{{ route('student-evaluation.index') }}">Your evaluations</a>
@endsection

@section('content')
    <header class="panel">
        <h1>{{ $evaluation->title }}</h1>
        <p>{{ $evaluation->subject->code }} · {{ $evaluation->subject->name }} · {{ $evaluation->section->name }}</p>
        <p class="class-meta">{{ $evaluation->instructor->full_name }} · {{ $evaluation->term->name }}{{ $evaluation->subject_term ? ' · '.$evaluation->subject_term->getLabel() : '' }}</p>
        <h2>{{ $questionnaire['title'] }}</h2>
        @if ($questionnaire['instructions'])
            <p>{{ $questionnaire['instructions'] }}</p>
        @endif
        @if ($questionnaire['ratings'])
            <ul class="rating-guide" aria-label="Rating guide">
                @foreach ($questionnaire['ratings'] as $value => $rating)
                    <li><strong>{{ $value }}</strong> {{ $rating }}</li>
                @endforeach
            </ul>
        @endif
    </header>

    @if ($errors->any())
        <p class="error" role="alert">Check the highlighted answers before submitting.</p>
    @endif
    @error('answers')
        <p class="error" role="alert">{{ $message }}</p>
    @enderror

    <form method="post" action="{{ route('student-evaluation.submit', $evaluation) }}">
        @csrf
        @foreach ($questionnaire['groups'] as $group)
            <section class="panel">
                <h2>{{ $group['title'] }}</h2>
                <ol class="questions">
                    @foreach ($group['questions'] as $id => $question)
                        <li class="question">
                            @if ($question['type'] === 'rating')
                                <fieldset @error("answers.$id") aria-describedby="error-{{ $id }}" @enderror>
                                    <legend>{{ $question['text'] }}</legend>
                                    <div class="options">
                                        @foreach ($questionnaire['ratings'] as $value => $rating)
                                            <label title="{{ $rating }}">
                                                <input type="radio" name="answers[{{ $id }}]" value="{{ $value }}"
                                                    @checked((string) $value === old("answers.$id"))
                                                    @required($loop->first && $question['required'])>
                                                {{ $value }}<span class="visually-hidden"> {{ $rating }}</span>
                                            </label>
                                        @endforeach
                                    </div>
                                </fieldset>
                            @else
                                <label class="label" for="answer-{{ $id }}">{{ $question['text'] }}</label>
                                <textarea id="answer-{{ $id }}" name="answers[{{ $id }}]" rows="3" maxlength="2000"
                                    @required($question['required']) @error("answers.$id") aria-describedby="error-{{ $id }}" aria-invalid="true" @enderror>{{ is_string(old("answers.$id")) ? old("answers.$id") : '' }}</textarea>
                            @endif
                            @error("answers.$id")
                                <p class="error" id="error-{{ $id }}">{{ $message }}</p>
                            @enderror
                        </li>
                    @endforeach
                </ol>
            </section>
        @endforeach
        <button type="submit">Submit evaluation</button>
    </form>
@endsection
