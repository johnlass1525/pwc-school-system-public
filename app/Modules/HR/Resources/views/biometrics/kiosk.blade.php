@php($theme = app(\App\Support\SchoolTheme::class))
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Biometric Attendance · {{ $theme->name() }}</title>
    <link rel="icon" href="{{ $theme->logoUrl() }}">
    @include('filament.branding-colors')
    <style>
        :root {
            color-scheme: light;
            --ink: #302319;
            --muted: #685a50;
            --accent: {{ $theme->shade(800, '#973602') }};
            --orange: {{ $theme->shade(500, '#f38418') }};
            font: 1rem/1.45 "Segoe UI", system-ui, sans-serif;
        }

        * { box-sizing: border-box; }
        [hidden] { display: none !important; }
        body { margin: 0; color: var(--ink); background: linear-gradient(123deg, var(--orange), {{ $theme->shade(200, '#ffba5a') }} 52%, {{ $theme->shade(300, '#ffa739') }}); }
        h1, h2, h3, p { margin: 0; }
        button, input { font: inherit; }
        button { cursor: pointer; }
        :focus-visible { outline: 3px solid var(--accent); outline-offset: 4px; }

        .kiosk {
            width: min(100%, 100rem);
            min-height: 100vh;
            min-height: 100svh;
            margin-inline: auto;
            display: flex;
            flex-direction: column;
            gap: 1.5rem;
            padding: clamp(1rem, 2.6vw, 2.6rem);
        }
        .brand { display: flex; align-items: center; gap: .85rem; }
        .brand img { width: 3rem; height: 3rem; flex: none; }
        .brand p { font-size: .87rem; font-weight: 650; }
        .brand h1 { font-size: clamp(1.35rem, 2.5vw, 2.1rem); line-height: 1.15; letter-spacing: -.025em; }

        .kiosk-panels {
            display: grid;
            grid-template-columns: minmax(0, 1.6fr) minmax(19rem, 1fr);
            align-items: center;
            gap: clamp(1rem, 2.4vw, 2rem);
            flex: 1;
        }
        .display { min-width: 0; display: grid; gap: .75rem; }
        .instruction {
            padding: .72rem 1rem;
            border: 2px solid {{ $theme->shade(600, '#d65d06') }};
            border-radius: .9rem;
            background: #fffefa;
            color: var(--accent);
            text-align: center;
            font-weight: 750;
            box-shadow: 0 5px 18px #833b1a27;
        }
        .media {
            position: relative;
            aspect-ratio: 16 / 10;
            isolation: isolate;
            overflow: hidden;
            border-radius: 1.35rem;
            background: #241917;
            box-shadow: 0 16px 42px #56260b59;
        }
        .media video { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; }
        .media-control {
            position: absolute;
            inset: auto .75rem .75rem auto;
            padding: .38rem .65rem;
            border: 1px solid #ffffff75;
            border-radius: .5rem;
            background: #211910e8;
            color: white;
            font-size: .78rem;
        }
        .media-control:focus-visible { outline-color: white; }

        .profile-display { position: absolute; inset: 0; border-radius: inherit; pointer-events: none; }
        .attendance-profile {
            --profile-border: var(--school-primary-700);
            --profile-ink: var(--school-primary-950);
            --profile-background: var(--school-primary-50);
            --portrait-background: var(--school-primary-100);
            display: grid;
            grid-template-columns: minmax(0, 2fr) minmax(0, 3fr);
            grid-template-rows: minmax(0, 1fr);
            align-items: center;
            height: 100%;
            gap: clamp(.75rem, 2vw, 1.8rem);
            padding: clamp(1rem, 2.5vw, 2.4rem);
            border: 3px solid var(--profile-border);
            border-radius: inherit;
            background: var(--profile-background);
            color: var(--profile-ink);
        }
        .attendance-profile-student {
            --profile-border: #6f42c1;
            --profile-ink: #351467;
            --profile-background: #fbf9ff;
            --portrait-background: #f0e8ff;
        }
        .profile-portrait {
            position: relative;
            display: grid;
            place-items: center;
            aspect-ratio: 3 / 4;
            max-height: 100%;
            overflow: hidden;
            border: 4px solid var(--profile-border);
            border-radius: .85rem;
            background: var(--portrait-background);
            color: var(--profile-border);
            font-size: clamp(1.6rem, 5vw, 4rem);
            font-weight: 750;
        }
        .attendance-profile-student .profile-portrait { aspect-ratio: 1; }
        .profile-portrait img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; }
        .profile-details { display: grid; justify-items: center; gap: .65rem; min-width: 0; text-align: center; }
        .profile-role, .profile-punch {
            width: 100%;
            padding: .55rem .6rem;
            border-radius: .55rem;
            background: var(--profile-border);
            color: white;
        }
        .profile-role { font-size: clamp(.82rem, 2vw, 1.3rem); font-weight: 750; text-transform: uppercase; }
        .profile-logo { width: clamp(2.65rem, 6vw, 5.25rem); height: auto; }
        .profile-name { font-size: clamp(1.05rem, 2.8vw, 2.25rem); line-height: 1.15; overflow-wrap: anywhere; }
        .profile-id { color: var(--muted); font-size: clamp(.83rem, 1.7vw, 1.15rem); overflow-wrap: anywhere; }
        .profile-punch {
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            gap: .15rem .65rem;
            font-size: clamp(.83rem, 1.8vw, 1.15rem);
        }

        .scanner {
            display: grid;
            align-content: space-between;
            gap: clamp(1.3rem, 3.2vh, 2rem);
            min-height: 35rem;
            padding: clamp(1.15rem, 2.75vw, 2.35rem);
            border: 1px solid #fff1dc;
            border-radius: 1.55rem;
            background: #fff;
            box-shadow: 0 18px 44px #75350f4d;
        }
        .clock { text-align: center; }
        .clock-date { color: var(--muted); font-weight: 600; }
        .clock-time {
            display: block;
            margin-top: .35rem;
            color: var(--accent);
            font: 700 clamp(1.85rem, 3.9vw, 3.4rem)/1.1 "Courier New", monospace;
            white-space: nowrap;
        }

        .scan-form { display: grid; gap: .6rem; }
        .scan-form label { font-weight: 750; }
        .card-code {
            width: 100%;
            min-height: 4.1rem;
            padding: .55rem .9rem;
            border: 2px solid var(--orange);
            border-radius: .85rem;
            color: var(--ink);
            background: #fffaf2;
            font-size: 1.45rem;
            text-align: center;
            letter-spacing: .14em;
        }
        .card-code::placeholder { color: #7d6e62; font-size: .94rem; letter-spacing: normal; }
        .card-code:focus {
            border-color: var(--accent);
            box-shadow: 0 0 0 .22rem color-mix(in srgb, var(--orange) 40%, transparent);
            outline: none;
        }
        .scan-help { color: var(--muted); font-size: .9rem; }
        .scan-feedback { height: 4.25rem; overflow: auto; }
        .message { padding: .65rem .8rem; border-radius: .65rem; font-size: .9rem; }
        .message.error { background: #fff0ed; color: #90291c; }

        .recent-taps { min-width: 0; padding-top: .9rem; border-top: 1px solid #e9dfd5; }
        .recent-taps h2 { margin-bottom: .5rem; color: var(--accent); font-size: .95rem; }
        .tap-list {
            display: grid;
            grid-auto-rows: 2.45rem;
            align-content: start;
            gap: .35rem;
            min-height: 8.05rem;
            margin: 0;
            padding: 0;
            list-style: none;
        }
        .tap-list li {
            display: grid;
            grid-template-columns: minmax(0, 1fr) auto auto;
            align-items: center;
            gap: clamp(.4rem, 1vw, .85rem);
            padding: .45rem .65rem;
            border-radius: .65rem;
            background: #f7f4f0;
            font-size: .83rem;
        }
        .tap-name { font-weight: 650; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .tap-direction, .tap-time, .tap-empty { white-space: nowrap; }
        .tap-direction, .tap-empty { color: var(--muted); }
        .tap-time { font-variant-numeric: tabular-nums; }

        .fingerprint-loader {
            position: fixed;
            inset: 0;
            z-index: 2;
            display: grid;
            place-items: center;
            padding: 1rem;
            pointer-events: none;
        }
        .fingerprint-loader-card {
            width: min(100%, 24rem);
            padding: 1.35rem 1.5rem 1.5rem;
            border: 2px solid var(--orange);
            border-radius: 1.15rem;
            background: white;
            box-shadow: 0 14px 44px #35190950;
            text-align: center;
        }
        .fingerprint-icon { display: block; width: 3.2rem; height: 3.2rem; margin: 0 auto .5rem; color: var(--accent); }
        .fingerprint-loader-title { color: var(--accent); font-size: 1.16rem; font-weight: 750; }
        .fingerprint-loader-help {
            margin-top: .3rem;
            color: var(--muted);
            font-size: .88rem;
        }
        .fingerprint-progress {
            height: .52rem;
            margin-top: .95rem;
            border-radius: 1rem;
            background-color: var(--orange);
            background-image: linear-gradient(135deg, var(--school-accent) 25%, transparent 25%, transparent 50%, var(--school-accent) 50%, var(--school-accent) 75%, transparent 75%);
            background-size: 1.1rem 1.1rem;
            animation: fingerprint-progress .65s linear infinite;
        }
        @keyframes fingerprint-progress {
            to { background-position: 1.1rem 0; }
        }
        @media (prefers-reduced-motion: reduce) {
            .fingerprint-progress { animation: none; }
        }

        @media (max-width: 800px) {
            .kiosk-panels { grid-template-columns: minmax(0, 1fr); align-content: start; }
            .display { display: contents; }
            .instruction { grid-row: 1; }
            .scanner { grid-row: 2; min-height: auto; }
            .media { grid-row: 3; aspect-ratio: 16 / 9; }
        }
        @media (max-width: 480px) {
            .attendance-profile { grid-template-columns: 4.5rem minmax(0, 1fr); padding: .7rem; }
            .profile-details { gap: .35rem; }
        }
    </style>
</head>
<body>
    <div class="kiosk">
        <header class="brand">
            <img src="{{ $theme->logoUrl() }}" width="48" height="48" alt="">
            <div>
                <p>{{ $theme->name() }}</p>
                <h1>Biometric Attendance</h1>
            </div>
        </header>

        <main class="kiosk-panels">
            <div class="display">
                <p class="instruction" id="scan-instruction">Tap your RFID card. If fingerprint verification is required, place your enrolled finger on the scanner first.</p>
                <div class="media">
                    <video id="welcome-video" muted loop playsinline preload="none"
                        poster="{{ asset('images/kiosk-welcome.webp') }}" aria-hidden="true">
                        <source src="{{ asset('images/kiosk-welcome.mp4') }}" type="video/mp4">
                    </video>
                    <button class="media-control" id="video-control" type="button" hidden>Play video</button>
                    <div class="profile-display" id="profile-display">
                        @includeWhen(isset($punch['type']), 'hr::biometrics.profile', ['punch' => $punch])
                    </div>
                </div>
            </div>

            <section class="scanner" aria-label="Attendance scanner">
                <div class="clock" data-time-zone="{{ config('app.timezone') }}">
                    <p class="clock-date" id="clock-date">{{ now()->format('l, F j, Y') }}</p>
                    <time class="clock-time" id="clock-time">{{ now()->format('g:i:s A') }}</time>
                </div>

                <form class="scan-form" id="scan-form" method="post" action="{{ route('biometric-kiosk.punch') }}" autocomplete="off">
                    @csrf
                    <label for="card-code">RFID card</label>
                    <input class="card-code" id="card-code" type="password" name="card_code"
                        placeholder="Tap your card" maxlength="64" required autofocus
                        aria-describedby="scan-instruction scan-help card-error"
                        aria-invalid="{{ $errors->has('card_code') ? 'true' : 'false' }}">
                    <p class="scan-help" id="scan-help">Wait for your attendance profile to appear.</p>
                    <div class="scan-feedback">
                        <p class="message error" id="card-error" role="alert" @unless($errors->has('card_code')) hidden @endunless>{{ $errors->first('card_code') }}</p>
                    </div>
                </form>

                <section class="recent-taps" aria-labelledby="recent-taps-heading">
                    <h2 id="recent-taps-heading">Recent Taps</h2>
                    <ul class="tap-list" id="tap-list" aria-live="polite">
                        @include('hr::biometrics.recent-taps')
                    </ul>
                </section>
            </section>
        </main>
    </div>

    <div class="fingerprint-loader" id="scan-pending" role="status" hidden>
        <div class="fingerprint-loader-card">
            <x-heroicon-o-finger-print class="fingerprint-icon" aria-hidden="true" />
            <p class="fingerprint-loader-title">Checking attendance…</p>
            <p class="fingerprint-loader-help">Keep your finger on the scanner if fingerprint verification is required.</p>
            <div class="fingerprint-progress" aria-hidden="true"></div>
        </div>
    </div>

    <script>
        const clockDate = document.querySelector('#clock-date');
        const clockTime = document.querySelector('#clock-time');
        const timeZone = clockDate.parentElement.dataset.timeZone;
        const dateFormat = new Intl.DateTimeFormat('en-PH', { dateStyle: 'full', timeZone });
        const timeFormat = new Intl.DateTimeFormat('en-PH', {
            hour: 'numeric', minute: '2-digit', second: '2-digit', hour12: true, timeZone,
        });

        function updateClock() {
            const now = new Date();
            clockDate.textContent = dateFormat.format(now);
            clockTime.textContent = timeFormat.format(now).toUpperCase();
            clockTime.dateTime = now.toISOString();
        }

        updateClock();
        window.setInterval(updateClock, 1000);

        const video = document.querySelector('#welcome-video');
        const videoControl = document.querySelector('#video-control');
        const profileDisplay = document.querySelector('#profile-display');
        let profileTimer;

        function clearProfile() {
            window.clearTimeout(profileTimer);
            profileDisplay.replaceChildren();
            videoControl.hidden = false;
        }

        function displayProfile() {
            const photo = profileDisplay.querySelector('#attendance-photo');
            if (photo) {
                photo.addEventListener('error', () => { photo.hidden = true; });
                if (photo.complete && !photo.naturalWidth) {
                    photo.hidden = true;
                }
            }

            videoControl.hidden = true;
            window.clearTimeout(profileTimer);
            profileTimer = window.setTimeout(clearProfile, 1200);
        }

        async function renderProfile(markup) {
            const profile = document.createRange().createContextualFragment(markup);
            const photo = profile.querySelector('#attendance-photo');
            if (photo) {
                const decoded = await Promise.race([
                    photo.decode().then(() => true, () => false),
                    new Promise(resolve => window.setTimeout(() => resolve(false), 150)),
                ]);
                photo.hidden = !decoded;
            }
            profileDisplay.replaceChildren(profile);
            displayProfile();
        }

        videoControl.hidden = false;
        video.addEventListener('play', () => { videoControl.textContent = 'Pause video'; });
        video.addEventListener('pause', () => { videoControl.textContent = 'Play video'; });
        videoControl.addEventListener('click', () => {
            if (video.paused) {
                video.play().catch(() => {});
            } else {
                video.pause();
            }
        });
        if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            video.play().catch(() => {});
        }
        if (profileDisplay.firstElementChild) {
            displayProfile();
        }

        const scanForm = document.querySelector('#scan-form');
        const cardCode = document.querySelector('#card-code');
        const scanPending = document.querySelector('#scan-pending');
        const cardError = document.querySelector('#card-error');
        const tapList = document.querySelector('#tap-list');

        function focusCard() {
            if (document.activeElement !== cardCode) {
                cardCode.focus({ preventScroll: true });
            }
        }

        function showError(message) {
            cardError.textContent = message;
            cardError.hidden = false;
            cardCode.setAttribute('aria-invalid', 'true');
        }

        document.addEventListener('click', focusCard);
        window.addEventListener('focus', focusCard);
        focusCard();

        cardCode.addEventListener('keydown', (event) => {
            if (event.key === 'Enter' && !event.isComposing) {
                event.preventDefault();
                scanForm.requestSubmit();
            }
        });

        scanForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (cardCode.readOnly) {
                return;
            }

            const scan = new FormData(scanForm);
            cardCode.readOnly = true;
            cardError.textContent = '';
            cardError.hidden = true;
            cardCode.setAttribute('aria-invalid', 'false');
            scanPending.hidden = false;

            try {
                const response = await fetch(scanForm.action, {
                    method: 'POST',
                    headers: { Accept: 'application/json' },
                    body: scan,
                });

                if (response.status === 419) {
                    window.location.reload();
                    return;
                }

                const result = await response.json();
                if (response.ok) {
                    tapList.innerHTML = result.recent_taps;
                    await renderProfile(result.profile);
                } else {
                    showError(result.errors?.card_code?.[0] ?? 'The scan could not be verified. Try again in a moment.');
                }
            } catch {
                showError('The kiosk could not confirm the scan. Try again in a moment.');
            } finally {
                cardCode.value = '';
                cardCode.readOnly = false;
                scanPending.hidden = true;
                focusCard();
            }
        });

        window.addEventListener('pageshow', (event) => {
            if (event.persisted) {
                clearProfile();
                cardCode.value = '';
                cardCode.readOnly = false;
                scanPending.hidden = true;
            }
            focusCard();
        });
    </script>
</body>
</html>
