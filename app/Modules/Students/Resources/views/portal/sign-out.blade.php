@use(Filament\Support\Icons\Heroicon)

<form method="post" action="{{ route('student-portal.logout') }}">
    @csrf
    <x-filament::button type="submit" size="sm" color="gray" :icon="Heroicon::OutlinedArrowLeftEndOnRectangle">Sign out</x-filament::button>
</form>
