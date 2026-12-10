<x-filament-panels::page>
    <x-filament::section>
        <x-slot name="heading">Grade-Sheet Encoding Main Page</x-slot>
        <x-slot name="description">Grades of terms taken before this system. They count on the curriculum checklist, the transcript and the graduation check.</x-slot>

        <div class="flex gap-8 text-sm">
            <div class="text-gray-600 dark:text-gray-400">Operation:</div>
            <ul class="space-y-2">
                @foreach ($this->operations() as $label => $url)
                    <li>
                        <a href="{{ $url }}" class="text-primary-600 underline hover:text-primary-500 dark:text-primary-400">{{ $label }}</a>
                    </li>
                @endforeach
            </ul>
        </div>
    </x-filament::section>
</x-filament-panels::page>
