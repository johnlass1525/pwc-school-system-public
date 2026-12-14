@use(App\Modules\Registrar\Models\Enrollment)
@use(App\Modules\Students\Enums\StudentPortalPage)

<x-filament-panels::layout.index>
    <div class="fi-page pwc-student-portal">
        <div class="fi-page-header-main-ctn">
            <header @class(['fi-header', 'fi-header-has-subheading' => $screen !== StudentPortalPage::Checklist])>
                <div>
                    <h1 class="fi-header-heading">{{ $screen->label() }}</h1>
                    @if ($screen !== StudentPortalPage::Checklist)
                        <p class="fi-header-subheading">{{ $student->full_name }} · {{ $student->student_no }}</p>
                    @endif
                </div>
            </header>

            <div class="fi-page-content">
                @if (isset($linkedStudents) && $linkedStudents->count() > 1)
                    <x-filament::section>
                        <form class="portal-fields" action="{{ route($portalRoute.'.page', $screen->value) }}" method="get">
                            <div>
                                <label for="linked-student">Student</label>
                                <x-filament::input.wrapper>
                                    <x-filament::input.select name="student" id="linked-student">
                                        @foreach ($linkedStudents as $linkedStudent)
                                            <option value="{{ $linkedStudent->id }}" @selected($linkedStudent->is($student))>{{ $linkedStudent->full_name }} · {{ $linkedStudent->student_no }}</option>
                                        @endforeach
                                    </x-filament::input.select>
                                </x-filament::input.wrapper>
                            </div>
                            <x-filament::button type="submit">View student</x-filament::button>
                        </form>
                    </x-filament::section>
                @endif
                @if ($screen === StudentPortalPage::Enrollment)
                    @include('filament.birthday-message', ['account' => $student])
                @endif
                @include('registrar::portal-messages')

                <x-filament::section>
                    @if ($screen->usesSelectedEnrollment() && $enrollment)
                        @php
                            $schoolYears = $enrollments->groupBy('term.school_year_id');
                            $semesters = $schoolYears->map(fn ($records) => $records->map(fn (Enrollment $record): array => [
                                'id' => (string) $record->term_id,
                                'label' => $record->term->type->getLabel(),
                            ])->values()->all())->all();
                        @endphp
                        <form class="portal-fields" action="{{ route($portalRoute.'.page', $screen->value) }}" method="get"
                            x-data="{ year: @js((string) $enrollment->term->school_year_id), semester: @js((string) $enrollment->term_id), semesters: @js($semesters) }">
                            @isset($linkedStudents)
                                <input type="hidden" name="student" value="{{ $student->id }}">
                            @endisset
                            <div>
                                <label for="school-year">School Year</label>
                                <x-filament::input.wrapper>
                                    <x-filament::input.select name="school_year" id="school-year" x-model="year"
                                        x-on:change="semester = semesters[$event.target.value][0].id">
                                        @foreach ($schoolYears as $id => $records)
                                            <option value="{{ $id }}" @selected($id === $enrollment->term->school_year_id)>{{ $records->first()->term->schoolYear->name }}</option>
                                        @endforeach
                                    </x-filament::input.select>
                                </x-filament::input.wrapper>
                            </div>
                            <div>
                                <label for="semester">Semester</label>
                                <x-filament::input.wrapper>
                                    <x-filament::input.select name="semester" id="semester" x-model="semester">
                                        <template x-for="option in semesters[year]" :key="option.id">
                                            <option :value="option.id" :selected="option.id === semester" x-text="option.label"></option>
                                        </template>
                                    </x-filament::input.select>
                                </x-filament::input.wrapper>
                            </div>
                            <x-filament::button type="submit">View</x-filament::button>
                        </form>
                    @endif

                    @if ($screen->usesSelectedEnrollment() && ! $enrollment)
                        <p class="portal-meta">{{ isset($linkedStudents) ? 'This student has no enrollment records yet.' : 'You have no enrollment records yet.' }}</p>
                    @else
                        @include('students::portal.records')
                    @endif
                </x-filament::section>
            </div>
        </div>
    </div>
</x-filament-panels::layout.index>
