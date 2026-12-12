<link rel="apple-touch-icon" href="/images/marketplace/app-192.png">
@php($organizerApp = ($organizerApp ?? false) || request()->routeIs('marketplace.public.organizer.*') || (request()->routeIs('marketplace.public.join','marketplace.public.account') && request()->query('role') === 'market'))
<link rel="manifest" href="/images/marketplace/{{ $organizerApp ? 'organizer' : 'app' }}.webmanifest">
<meta name="theme-color" content="#153f31">
<meta name="apple-mobile-web-app-title" content="{{ $organizerApp ? 'Market Desk' : 'Markets & Makers' }}">
<meta name="mobile-web-app-capable" content="yes">
<script>
    if ('serviceWorker' in navigator && window.isSecureContext) {
        navigator.serviceWorker.register('/mm-worker.js').catch(() => {});
    }
</script>
