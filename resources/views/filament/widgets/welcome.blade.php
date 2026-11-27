<x-filament-widgets::widget>
    <div class="pwc-welcome">
        <div class="pwc-welcome__intro">
            <div>
                <p class="pwc-welcome__date">{{ now()->format('l, F j, Y') }}</p>
                <h2 class="pwc-welcome__title">{{ $greeting }}, {{ $name }}</h2>
                <p class="pwc-welcome__school">{{ config('school.name', config('app.name')) }}</p>
            </div>
            <div class="pwc-welcome__badges">
                @if ($schoolYear)
                    <x-filament::badge color="primary" icon="heroicon-m-academic-cap">S.Y. {{ $schoolYear }}</x-filament::badge>
                @else
                    <x-filament::badge color="warning">No current school year set</x-filament::badge>
                @endif
                @if ($term)
                    <x-filament::badge color="gray">{{ $term }}</x-filament::badge>
                @endif
            </div>
        </div>

        @if ($actions !== [])
            <div class="pwc-welcome__actions">
                @foreach ($actions as $action)
                    <a href="{{ $action['url'] }}" class="pwc-quick pwc-quick--{{ $action['color'] }}">
                        <x-filament::icon :icon="$action['icon']" class="pwc-quick__icon" />
                        <span>{{ $action['label'] }}</span>
                    </a>
                @endforeach
            </div>
        @endif
    </div>
</x-filament-widgets::widget>
