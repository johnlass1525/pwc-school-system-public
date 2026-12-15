@php($theme = app(\App\Support\SchoolTheme::class))

<style>
    body.fi-body {
        min-height: 100dvh;
        background:
            radial-gradient(circle at 15% 10%, rgb(255 255 255 / 0.10) 0, transparent 40%),
            radial-gradient(circle at 85% 90%, color-mix(in srgb, var(--school-accent) 22%, transparent) 0, transparent 45%),
            linear-gradient(160deg, var(--school-primary-900) 0%, var(--school-primary-700) 45%, var(--school-primary-950) 100%) fixed !important;
    }
    .fi-simple-main-ctn { padding: 0.75rem; }
    .fi-simple-layout .fi-simple-main {
        max-width: 26rem;
        margin-block: 0.25rem;
        padding: clamp(0.875rem, 4vw, 1.5rem);
        border-radius: 1.25rem !important;
        box-shadow: 0 25px 50px -12px rgb(0 0 0 / 0.45) !important;
        border-top: 5px solid var(--school-accent);
        overflow: hidden;
    }
    .dark .fi-simple-main { background: color-mix(in srgb, var(--school-primary-950) 60%, #121212) !important; }

    .pwc-login-brand { display: flex; flex-direction: column; align-items: center; text-align: center; margin-bottom: 0.5rem; }
    .pwc-login-brand__seal {
        width: clamp(3rem, 9dvh, 5rem);
        height: auto;
        aspect-ratio: 1;
        border-radius: 9999px;
        background: #fff;
        padding: 0.25rem;
        object-fit: contain;
        box-shadow: 0 0 0 4px var(--school-primary-50), 0 8px 20px -6px color-mix(in srgb, var(--school-primary-900) 45%, transparent);
    }
    .pwc-login-brand__school {
        margin-top: 0.5rem;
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
    .pwc-login-brand__rule { width: 3rem; height: 2px; background: var(--school-accent); border-radius: 2px; margin-top: 0.5rem; }

    .pwc-login-options {
        display: grid;
        grid-template-columns: minmax(0, 1.15fr) minmax(0, 0.65fr) minmax(0, 1.2fr);
        gap: .25rem;
        margin: 0.625rem 0 0.875rem;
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
    .fi-simple-page-content,
    .fi-simple-page .fi-sc-form,
    .fi-simple-page .fi-sc-has-gap,
    .fi-simple-page .pwc-student-auth-form { row-gap: 0.75rem; }
    .fi-simple-page .fi-btn { min-height: 2.5rem; padding-block: 0.5rem; font-weight: 600; }
    .fi-simple-page .fi-input-wrp { min-height: 2.5rem; }
    .pwc-login-account {
        display: grid;
        grid-template-columns: auto minmax(0, 1fr);
        align-items: center;
        gap: 0.75rem;
    }
    .pwc-student-auth-form .pwc-login-account label { margin: 0; }

    .pwc-login-footer { margin-top: 0.75rem; text-align: center; font-size: 0.75rem; color: rgb(107 114 128); }
    .pwc-login-footer + .pwc-login-footer { margin-top: 0.375rem; }

    @media (max-width: 640px) {
        .fi-simple-main-ctn { align-items: flex-start; }
        .pwc-login-brand__school { font-size: 1rem; }
        .fi-simple-page :is(input, select) { font-size: 16px; }
    }

    @media (max-width: 480px) {
        .pwc-login-brand {
            display: grid;
            grid-template-columns: auto minmax(0, 1fr);
            column-gap: 0.75rem;
            row-gap: 0.125rem;
            text-align: start;
        }
        .pwc-login-brand__seal { grid-row: span 2; width: 3rem; }
        .pwc-login-brand__school { align-self: end; margin-top: 0; font-size: 0.875rem; }
        .pwc-login-brand__system { align-self: start; margin-top: 0; font-size: 0.625rem; }
        .pwc-login-brand__rule { display: none; }
    }
</style>

<div class="pwc-login-brand">
    <img class="pwc-login-brand__seal" src="{{ $theme->logoUrl() }}" alt="" width="104" height="104">
    <div class="pwc-login-brand__school">{{ config('school.name') }}</div>
    <div class="pwc-login-brand__system">{{ $theme->name() }}</div>
    <div class="pwc-login-brand__rule"></div>
</div>

@php($portalOptions = [
    'student' => ['Student/Parent', route('student-portal.login')],
    'faculty' => ['Faculty', route('filament.faculty.auth.login')],
    'admin' => ['Administration', route('filament.admin.auth.login')],
])
@php($activePortal = filament()->getId() === 'parent' ? 'student' : filament()->getId())
<nav class="pwc-login-options" aria-label="Choose where to sign in">
    @foreach ($portalOptions as $portal => [$label, $url])
        <a href="{{ $url }}" aria-current="{{ $activePortal === $portal ? 'page' : 'false' }}">{{ $label }}</a>
    @endforeach
</nav>
