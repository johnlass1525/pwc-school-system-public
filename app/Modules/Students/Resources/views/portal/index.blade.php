@extends('students::portal.layout')

@use(App\Modules\Students\Enums\StudentPortalPage)

@section('title', $screen->label())

@section('account')
    <form method="post" action="{{ route('student-portal.logout') }}">
        @csrf
        <button type="submit">Sign out</button>
    </form>
@endsection

@section('content')
    @php
        $enrollmentPage = StudentPortalPage::Enrollment;
        $groups = collect(StudentPortalPage::cases())->filter(fn ($page) => $page->group() !== null)->groupBy(fn ($page) => $page->group());
        $pageUrl = fn ($page) => route('student-portal.page', array_filter([
            'screen' => $page->value,
            'enrollment' => $page->usesSelectedEnrollment() ? $enrollment?->id : null,
        ]));
    @endphp
    <div class="portal-layout">
        <nav class="portal-nav" aria-label="Student Portal">
            <a href="{{ $pageUrl($enrollmentPage) }}" @if ($screen === $enrollmentPage) aria-current="page" @endif>Enrollment</a>
            @foreach ($groups as $group => $pages)
                <details @if ($screen->group() === $group || $screen === $enrollmentPage) open @endif>
                    <summary>{{ $group }}</summary>
                    @foreach ($pages as $page)
                        <a href="{{ $pageUrl($page) }}" @if ($screen === $page) aria-current="page" @endif>{{ $page->label() }}</a>
                    @endforeach
                </details>
            @endforeach
        </nav>
        <main class="portal-card">
            <p class="portal-meta">{{ $student->full_name }} · {{ $student->student_no }}</p>
            <h1>{{ $screen->label() }}</h1>

            @if ($screen->usesSelectedEnrollment() && $enrollment)
                <form class="portal-fields" action="{{ route('student-portal.page', $screen->value) }}" method="get">
                    <div>
                        <label for="enrollment">School Year / Semester</label>
                        <select name="enrollment" id="enrollment">
                            @foreach ($enrollments as $option)
                                <option value="{{ $option->id }}" @selected($option->id === $enrollment->id)>{{ $option->term->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <button type="submit">View</button>
                </form>
            @endif

            @if ($screen->usesSelectedEnrollment() && ! $enrollment)
                <p class="portal-meta">You have no enrollment records yet.</p>
            @else
                @include('students::portal.records')
            @endif
        </main>
    </div>
@endsection
