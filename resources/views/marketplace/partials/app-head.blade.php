<link rel="apple-touch-icon" href="/images/marketplace/app-192.png">
@php($organizerApp = ($organizerApp ?? false) || request()->routeIs('marketplace.public.organizer.*') || (request()->routeIs('marketplace.public.join','marketplace.public.account') && request()->query('role') === 'market'))
@php($forestryApp = request()->routeIs('marketplace.public.modern-forestry.app'))
<link rel="manifest" href="/images/marketplace/{{ $forestryApp ? 'modern-forestry' : ($organizerApp ? 'organizer' : 'app') }}.webmanifest">
<meta name="theme-color" content="#153f31">
<meta name="apple-mobile-web-app-title" content="{{ $forestryApp ? 'Modern Forestry' : ($organizerApp ? 'Market Desk' : 'Markets & Makers') }}">
<meta name="mobile-web-app-capable" content="yes">
<script>
    if ('serviceWorker' in navigator && window.isSecureContext) {
        navigator.serviceWorker.register('/mm-worker.js').catch(() => {});
    }
</script>
