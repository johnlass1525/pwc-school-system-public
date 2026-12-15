@if ($birthdayMessage = app(\App\Modules\Accounts\Services\SystemParameters::class)->birthdayMessage($account ?? auth()->user()))
    <style>
        .pwc-birthday-banner {
            display: grid;
            grid-template-columns: minmax(0, 1fr) auto;
            align-items: center;
            gap: 0.5rem;
            overflow: hidden;
            border: 1px solid #9866d3;
            border-radius: 1rem;
            padding: 0.875rem clamp(0.875rem, 3vw, 2rem);
            color: #fff;
            background:
                radial-gradient(ellipse at 95% 0%, #e976b969, transparent 45%),
                linear-gradient(115deg, #34206b, #612c88 60%, #852762);
        }

        .fi-panel-admin .pwc-birthday-banner {
            margin-block-start: 0.5rem;
        }

        .pwc-birthday-banner__message {
            margin: 0;
            font-size: clamp(1rem, 0.875rem + 0.55vw, 1.375rem);
            font-weight: 650;
            line-height: 1.5;
            overflow-wrap: anywhere;
            white-space: pre-wrap;
        }

        .pwc-birthday-banner__art {
            position: relative;
            width: 12em;
            height: 7em;
            font-size: clamp(0.45rem, 2vw, 1rem);
            pointer-events: none;
        }

        .pwc-birthday-banner__art::before {
            position: absolute;
            inset: 0 1.5em;
            border-radius: 50%;
            background: radial-gradient(ellipse, #ffd9ed54, transparent 72%);
            content: '';
        }

        .pwc-birthday-banner__confetti {
            position: absolute;
            top: 1.1em;
            left: 0.4em;
            width: 0.28em;
            height: 0.28em;
            border-radius: 50%;
            background: #ffe092;
            box-shadow:
                1em 2.6em #d1b8ff, 0.3em 4.1em #ff8fc5, 2.2em 0.1em #82eee4,
                2.45em 5em #ffe092, 8.85em 0.3em #d1b8ff, 10.15em 4em #ffe092,
                8.1em 4.5em #ff8fc5, 11em 0.9em #82eee4, 11.3em 3.2em #ff8fc5;
        }

        .pwc-birthday-banner__balloon {
            position: absolute;
            width: 2.85em;
            height: 3.55em;
            border-radius: 50% 50% 48% 48% / 44% 44% 56% 56%;
            background:
                radial-gradient(ellipse at 29% 25%, #ffffffb8, #ffffff00 31%),
                linear-gradient(145deg, var(--balloon-light), var(--balloon-shade));
            box-shadow: inset -0.2em -0.3em 0.6em #35205233, 0 0.2em 0.45em #35205244;
            transform: rotate(var(--balloon-angle));
        }

        .pwc-birthday-banner__balloon::before {
            position: absolute;
            top: calc(100% - 0.05em);
            left: calc(50% - 0.16em);
            width: 0.32em;
            height: 0.18em;
            border-radius: 50% 50% 25% 25%;
            background: var(--balloon-shade);
            content: '';
        }

        .pwc-birthday-banner__balloon::after {
            position: absolute;
            top: calc(100% + 0.13em);
            left: 50%;
            width: 0.55em;
            height: 1.75em;
            border-inline-start: 1px solid #fce8ffb8;
            border-radius: 50%;
            content: '';
        }

        .pwc-birthday-banner__balloon--teal {
            top: 1.65em;
            left: 2.45em;
            --balloon-light: #a5fcec;
            --balloon-shade: #19a6ad;
            --balloon-angle: -19deg;
        }

        .pwc-birthday-banner__balloon--pink {
            top: 1.45em;
            left: 6.9em;
            --balloon-light: #ffc1df;
            --balloon-shade: #eb508c;
            --balloon-angle: 18deg;
        }

        .pwc-birthday-banner__balloon--gold {
            top: 0.35em;
            left: 4.65em;
            --balloon-light: #fff2ac;
            --balloon-shade: #f1a542;
            --balloon-angle: -4deg;
        }
    </style>

    <aside class="pwc-birthday-banner">
        <p class="pwc-birthday-banner__message">{{ $birthdayMessage }}</p>

        <div class="pwc-birthday-banner__art" aria-hidden="true">
            <span class="pwc-birthday-banner__confetti"></span>
            <span class="pwc-birthday-banner__balloon pwc-birthday-banner__balloon--teal"></span>
            <span class="pwc-birthday-banner__balloon pwc-birthday-banner__balloon--pink"></span>
            <span class="pwc-birthday-banner__balloon pwc-birthday-banner__balloon--gold"></span>
        </div>
    </aside>
@endif
