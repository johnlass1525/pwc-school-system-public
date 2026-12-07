{{-- School-branded header + maroon theme for the sign-in page (rendered only on Login via a scoped render hook). --}}
<style>
    body.fi-body {
        min-height: 100vh;
        background:
            radial-gradient(circle at 15% 10%, rgb(255 255 255 / 0.10) 0, transparent 40%),
            radial-gradient(circle at 85% 90%, rgb(255 210 120 / 0.12) 0, transparent 45%),
            linear-gradient(160deg, #5c1a2a 0%, #7a1f33 45%, #3b0d18 100%) fixed !important;
    }
    .fi-simple-layout { min-height: 100vh; }
    .fi-simple-main-ctn { padding: 1.5rem 1rem; }
    .fi-simple-main {
        border-radius: 1.25rem !important;
        box-shadow: 0 25px 50px -12px rgb(0 0 0 / 0.45) !important;
        border-top: 5px solid #c9a227;
        overflow: hidden;
    }
    .dark .fi-simple-main { background: #1f1115 !important; }

    .pwc-login-brand { display: flex; flex-direction: column; align-items: center; text-align: center; margin-bottom: 0.5rem; }
    .pwc-login-brand__seal {
        width: 6.5rem; height: 6.5rem;
        border-radius: 9999px;
        background: #fff;
        padding: 0.25rem;
        box-shadow: 0 0 0 4px #fdf2f4, 0 8px 20px -6px rgb(92 26 42 / 0.45);
    }
    .pwc-login-brand__school {
        margin-top: 0.875rem;
        font-family: Georgia, 'Times New Roman', serif;
        font-size: 1.125rem; font-weight: 700; line-height: 1.3;
        color: #6e1d30; letter-spacing: 0.01em;
    }
    .dark .pwc-login-brand__school { color: #f5c6cf; }
    .pwc-login-brand__system {
        margin-top: 0.25rem;
        font-size: 0.6875rem; font-weight: 700; letter-spacing: 0.18em; text-transform: uppercase;
        color: #a8892a;
    }
    .pwc-login-brand__rule { width: 3rem; height: 2px; background: #c9a227; border-radius: 2px; margin-top: 0.75rem; }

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
</style>

<div class="pwc-login-brand">
    <img class="pwc-login-brand__seal" src="{{ asset('images/school-logo.png') }}" alt="{{ config('school.name') }} seal" width="104" height="104">
    <div class="pwc-login-brand__school">{{ config('school.name') }}</div>
    <div class="pwc-login-brand__system">{{ config('app.name') }}</div>
    <div class="pwc-login-brand__rule"></div>
</div>
