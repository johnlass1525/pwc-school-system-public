@extends('students::portal.auth-layout')

@use(App\Modules\Students\Services\ParentPortalAccounts)

@section('heading', 'Choose your Parent Portal credentials')

@section('content')
    @if ($errors->any())
        <p class="portal-error" role="alert">{{ $errors->first() }}</p>
    @endif
    <form class="pwc-student-auth-form" method="post" action="{{ route('parent-portal.complete-setup') }}">
        @csrf
        <div>
            <label for="username">New username</label>
            <x-filament::input.wrapper>
                <x-filament::input id="username" name="username" value="{{ old('username') }}" type="text" autocomplete="username" maxlength="50" required autofocus />
            </x-filament::input.wrapper>
        </div>
        <div>
            <label for="password">New password</label>
            <x-filament::input.wrapper>
                <x-filament::input id="password" name="password" type="password" autocomplete="new-password" :minlength="ParentPortalAccounts::MIN_PERSONAL_PASSWORD_LENGTH" required />
            </x-filament::input.wrapper>
            <p class="portal-meta">Use at least {{ ParentPortalAccounts::MIN_PERSONAL_PASSWORD_LENGTH }} characters.</p>
        </div>
        <div>
            <label for="password-confirmation">Confirm password</label>
            <x-filament::input.wrapper>
                <x-filament::input id="password-confirmation" name="password_confirmation" type="password" autocomplete="new-password" required />
            </x-filament::input.wrapper>
        </div>
        <x-filament::button type="submit">Save credentials and sign in</x-filament::button>
    </form>
@endsection
