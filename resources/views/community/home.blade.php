<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#183e34">
    <meta name="apple-mobile-web-app-title" content="Everbranch Community">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Everbranch Community</title>
    <link rel="manifest" href="/community-assets/manifest.webmanifest">
    <link rel="apple-touch-icon" href="/community-assets/icon-180.png">
    <link rel="icon" type="image/png" href="/community-assets/icon-192.png">
    <link rel="stylesheet" href="/community-assets/app.css">
    <script defer src="/community-assets/app.js"></script>
</head>
<body>
    <a class="skip" href="#rosters">Skip to rosters</a>
    <header class="masthead">
        <div class="masthead-inner">
            <a class="brand" href="/community/home?tenant=wren-family-soccer">
                <img alt="" src="/community-assets/icon-180.png" width="36" height="36">
                Everbranch Community
            </a>
            <button type="button" id="install-button" class="button secondary" aria-controls="install-help" aria-expanded="false" hidden>
                <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v12m-5-5 5 5 5-5M4 16v4h16v-4"/></svg>
                Install app
            </button>
        </div>
    </header>
    <p id="offline" class="offline" role="status" hidden>You’re offline. Reconnect to open a roster or change alerts.</p>
    <main class="content" id="rosters">
        <aside id="install-help" class="install-help" tabindex="-1" aria-labelledby="install-title" hidden>
            <h2 id="install-title">Install Everbranch Community</h2>
            <p id="install-instructions"></p>
        </aside>
        <h1>Program rosters</h1>
        <div class="layout">
            <section class="programs" aria-label="Your programs">
                @foreach ($programs as $program)
                    <article class="program">
                        <img class="program-photo" src="/community-assets/{{ $program['key'] === 'soccer' ? 'soccer' : 'watershed' }}.webp" alt="" width="780" height="410">
                        <div class="program-body">
                            <h2>{{ $program['name'] }}</h2>
                            <div class="program-links">
                                <a class="button" aria-label="Open {{ $program['name'] }} roster" href="{{ $program['rosterUrl'] }}">Open roster</a>
                                @if ($program['key'] === 'soccer')
                                    <a class="text-link" href="/soccer/shirts?tenant=wren-family-soccer">T-shirt reconciliation</a>
                                @endif
                            </div>
                        </div>
                    </article>
                @endforeach
            </section>
            <section class="notices" aria-labelledby="notification-title">
                <div class="bell-mark" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8a6 6 0 0 0-12 0c0 6-2 7-2 9h16c0-2-2-3-2-9ZM10 20a2.5 2.5 0 0 0 4 0"/></svg>
                </div>
                <h2 id="notification-title">Signup alerts</h2>
                <p>Get a phone notification when a family signs up for one of your programs.</p>
                <p id="push-status" class="push-status" aria-live="polite"></p>
                <button id="push-action" class="button" type="button" hidden>Enable alerts</button>
                @if ($organizerTextUrl)
                    <p><a class="text-link" href="{{ $organizerTextUrl }}">Manage organizer text messages</a></p>
                @endif
                <noscript><p class="push-status">Turn on JavaScript to manage alerts on this device.</p></noscript>
            </section>
        </div>
    </main>
    <script type="application/json" id="community-push-config">@json($pushConfig)</script>
</body>
</html>
