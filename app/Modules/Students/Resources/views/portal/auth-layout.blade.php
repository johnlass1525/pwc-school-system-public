<x-filament-panels::layout.simple>
    <div class="fi-simple-page">
        @include('filament.auth.login-brand')

        <div class="fi-simple-page-content">
            <x-filament-panels::header.simple :logo="false" :heading="trim($__env->yieldContent('heading'))" />
            @yield('content')
        </div>

        @include('filament.auth.login-footer')
    </div>
</x-filament-panels::layout.simple>
