@php($theme = app(\App\Support\SchoolTheme::class))

<style>
    body.fi-body {
        min-height: 100vh;
        background:
            radial-gradient(circle at 15% 10%, rgb(255 255 255 / 0.10) 0, transparent 40%),
            radial-gradient(circle at 85% 90%, color-mix(in srgb, var(--school-accent) 22%, transparent) 0, transparent 45%),
            linear-gradient(160deg, var(--school-primary-900) 0%, var(--school-primary-700) 45%, var(--school-primary-950) 100%) fixed !important;
    }
    .fi-simple-layout { min-height: 100vh; }
    .fi-simple-main-ctn { padding: 1.5rem 1rem; }
    .fi-simple-main {
        border-radius: 1.25rem !important;
        box-shadow: 0 25px 50px -12px rgb(0 0 0 / 0.45) !important;
        border-top: 5px solid var(--school-accent);
        overflow: hidden;
    }
    .dark .fi-simple-main { background: color-mix(in srgb, var(--school-primary-950) 60%, #121212) !important; }

    .pwc-login-brand { display: flex; flex-direction: column; align-items: center; text-align: center; margin-bottom: 0.5rem; }
    .pwc-login-brand__seal {
        width: 6.5rem; height: 6.5rem;
        border-radius: 9999px;
        background: #fff;
        padding: 0.25rem;
        object-fit: contain;
        box-shadow: 0 0 0 4px var(--school-primary-50), 0 8px 20px -6px color-mix(in srgb, var(--school-primary-900) 45%, transparent);
    }
    .pwc-login-brand__school {
        margin-top: 0.875rem;
        font-family: Georgia, 'Times New Roman', serif;
        font-size: 1.125rem; font-weight: 700; line-height: 1.3;
        color: var(--school-primary-800); letter-spacing: 0.01em;
    }
    .dark .pwc-login-brand__school { color: var(--school-primary-200); }
    .pwc-login-brand__system {
        margin-top: 0.25rem;
        font-size: 0.6875rem; font-weight: 700; letter-spacing: 0.18em; text-transform: uppercase;
        color: var(--school-primary-700);
    }
    .dark .pwc-login-brand__system { color: var(--school-primary-200); }
    .pwc-login-brand__rule { width: 3rem; height: 2px; background: var(--school-accent); border-radius: 2px; margin-top: 0.75rem; }

    .pwc-login-options {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: .25rem;
        margin: 1rem 0 1.25rem;
        padding: .25rem;
        border: 1px solid var(--school-primary-100);
        border-radius: .625rem;
        background: var(--school-primary-50);
    }
    .pwc-login-options a {
        display: grid;
        min-height: 2.5rem;
        place-items: center;
        padding: .375rem .25rem;
        border-radius: .375rem;
        color: var(--school-primary-800);
        font-size: .75rem;
        font-weight: 600;
        text-align: center;
        overflow-wrap: anywhere;
    }
    .pwc-login-options a:hover { background: var(--school-primary-100); }
    .pwc-login-options a[aria-current="page"] { background: var(--school-primary-700); color: #fff; }
    .pwc-login-options a:focus-visible { outline: 2px solid var(--school-primary-500); outline-offset: 2px; }
    .dark .pwc-login-options { background: var(--school-primary-950); border-color: var(--school-primary-800); }
    .dark .pwc-login-options a { color: var(--school-primary-100); }
    .dark .pwc-login-options a:hover, .dark .pwc-login-options a[aria-current="page"] { background: var(--school-primary-700); }

    .fi-simple-header { margin-top: 0.25rem; }
    .fi-simple-header-heading { font-size: 1.25rem !important; }
    .fi-simple-page .fi-btn { padding-block: 0.625rem; font-weight: 600; }
    .fi-simple-page .fi-input-wrp { min-height: 2.75rem; }

    .pwc-login-footer { margin-top: 1.25rem; text-align: center; font-size: 0.75rem; color: rgb(107 114 128); }

    /* Phones: edge-to-edge card, bigger tap targets, no zoom on focus (16px inputs) */
    @media (max-width: 640px) {
        .fi-simple-main-ctn { padding: 1rem 0.75rem; align-items: flex-start; }
        .fi-simple-main { padding: 1.5rem 1.25rem !important; margin-top: 1.5rem; }
        .pwc-login-brand__seal { width: 5.25rem; height: 5.25rem; }
        .pwc-login-brand__school { font-size: 1rem; }
        .fi-simple-page input { font-size: 16px !important; }
        .fi-simple-page .fi-btn { padding-block: 0.75rem; }
    }

    @media (max-height: 840px) {
        .fi-simple-main { margin-block: .5rem; padding-block: 1.5rem !important; }
        .pwc-login-brand__seal { width: 4.75rem; height: 4.75rem; }
    }

    @media (max-width: 420px) {
        .pwc-login-options { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
</style>

<div class="pwc-login-brand">
    <img class="pwc-login-brand__seal" src="{{ $theme->logoUrl() }}" alt="" width="104" height="104">
    <div class="pwc-login-brand__school">{{ config('school.name') }}</div>
    <div class="pwc-login-brand__system">{{ $theme->name() }}</div>
    <div class="pwc-login-brand__rule"></div>
</div>

@php($portalOptions = [
    'student' => ['Student', route('student-portal.login')],
    'parent' => ['Parent', route('parent-portal.login')],
    'faculty' => ['Faculty', route('filament.faculty.auth.login')],
    'admin' => ['Administration', route('filament.admin.auth.login')],
])
<nav class="pwc-login-options" aria-label="Choose where to sign in">
    @foreach ($portalOptions as $portal => [$label, $url])
        <a href="{{ $url }}" aria-current="{{ filament()->getId() === $portal ? 'page' : 'false' }}">{{ $label }}</a>
    @endforeach
</nav>
