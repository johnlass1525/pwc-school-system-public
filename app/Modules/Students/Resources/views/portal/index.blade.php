<x-filament-panels::layout.index>
    <div class="fi-page pwc-student-portal">
        <div class="fi-page-header-main-ctn">
            <header class="fi-header fi-header-has-subheading">
                <div>
                    <h1 class="fi-header-heading">{{ $screen->label() }}</h1>
                    <p class="fi-header-subheading">{{ $student->full_name }} · {{ $student->student_no }}</p>
                </div>
            </header>

            <div class="fi-page-content">
                <x-filament::section>
                    @if ($screen->usesSelectedEnrollment() && $enrollment)
                        <form class="portal-fields" action="{{ route('student-portal.page', $screen->value) }}" method="get">
                            <div>
                                <label for="enrollment">School Year / Semester</label>
                                <x-filament::input.wrapper>
                                    <x-filament::input.select name="enrollment" id="enrollment">
                                        @foreach ($enrollments as $option)
                                            <option value="{{ $option->id }}" @selected($option->id === $enrollment->id)>{{ $option->term->name }}</option>
                                        @endforeach
                                    </x-filament::input.select>
                                </x-filament::input.wrapper>
                            </div>
                            <x-filament::button type="submit">View</x-filament::button>
                        </form>
                    @endif

                    @if ($screen->usesSelectedEnrollment() && ! $enrollment)
                        <p class="portal-meta">You have no enrollment records yet.</p>
                    @else
                        @include('students::portal.records')
                    @endif
                </x-filament::section>
            </div>
        </div>
    </div>
</x-filament-panels::layout.index>
