<link rel="apple-touch-icon" href="/images/marketplace/{{ ($basketPreview ?? false) ? 'basket/' : '' }}app-192.png">
@php($organizerApp = request()->routeIs('marketplace.public.organizer.*') && app(\App\Services\Marketplace\MarketplaceAccess::class)->canUseOrganizerApp(request()))
@php($forestryApp = request()->routeIs('marketplace.public.modern-forestry.app'))
@if($organizerApp)
    <link rel="manifest" href="{{ route('marketplace.public.organizer.manifest') }}" crossorigin="use-credentials">
@else
    <link rel="manifest" href="/images/marketplace/{{ $forestryApp ? 'modern-forestry' : (($basketPreview ?? false) ? 'basket/app' : 'app') }}.webmanifest">
@endif
<meta name="theme-color" content="@yield('theme-color', ($basketPreview ?? false) && !$forestryApp ? '#354b36' : '#153f31')">
<meta name="apple-mobile-web-app-title" content="{{ $forestryApp ? 'Modern Forestry' : ($organizerApp ? 'Market Desk' : \App\Services\Marketplace\MarketplaceBrand::name()) }}">
<meta name="mobile-web-app-capable" content="yes">
<script>
    if ('serviceWorker' in navigator && window.isSecureContext) {
        navigator.serviceWorker.register('/mm-worker.js').catch(() => {});
    }
</script>
