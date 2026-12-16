<link rel="stylesheet" href="{{ asset('css/website-catalog.css') }}?v=inventory-2">
@php
    $menuTenant = $site->tenant ?? request()->attributes->get('current_tenant');
    $menuScope = $menuTenant ? ['tenant' => $menuTenant->slug] : [];
    $trialMenu = $trialCatalog ?? false;
    $storeMenu = !$trialMenu && $menuTenant && app(\App\Services\ManagedWebsite\StoreReadiness::class)->isStore($menuTenant);
    $sections = ['products' => 'Products', 'collections' => 'Collections'];
    if (!$trialMenu) {
        if (!$storeMenu || app(\App\Services\Tenancy\TenantModuleAccessResolver::class)->canAccess($menuTenant->id, 'customers')) {
            $sections['customers'] = 'Customers';
        }
        $sections['orders'] = 'Orders';
    }
@endphp
<div class="eb-store-nav" x-data="{ expanded: false }" x-on:keydown.escape.window="if(expanded){expanded = false; $refs.switcher.focus()}" x-on:click.outside="expanded = false">
    <button type="button" x-ref="switcher" class="eb-store-selector" hidden aria-expanded="false" x-init="$el.hidden = false" x-on:click="expanded = !expanded" x-bind:aria-expanded="expanded" aria-controls="store-management-links">
        <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"><path d="M3 10h18l-2-6H5l-2 6Zm2 1v9h14v-9M9 20v-6h6v6M3 10c0 3 4.5 3 4.5 0 0 3 4.5 3 4.5 0 0 3 4.5 3 4.5 0 0 3 4.5 3 4.5 0"/></svg>
        Store menu
        <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.7" stroke-linecap="round"><path d="M5 12h14"/><path class="eb-store-plus" d="M12 5v14"/></svg>
    </button>
<nav id="store-management-links" aria-label="Store management" class="flex flex-wrap gap-2">
    @if(isset($site))<a @if(request()->routeIs('managed-website.index')) aria-current="page" @endif class="rounded-lg px-4 py-2 text-sm font-semibold text-zinc-600 hover:bg-zinc-100" href="{{ route('managed-website.index', ['tenant' => $site->tenant->slug]) }}">Website</a>@endif
    @if(!isset($site) || $site->exists)
    @foreach($sections as $entity => $label)
        @php
            $active = request()->routeIs('managed-website.'.$entity.'.*') || ($entity === 'customers' && request()->routeIs('marketing.customers*'));
            $destination = $entity === 'customers' && $storeMenu && auth()->user()?->canAccessMarketing()
                ? 'marketing.customers' : 'managed-website.'.$entity.'.index';
        @endphp
        <a href="{{ route($destination, $menuScope) }}" @if($active) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
    @if($canPreview ?? false)<a href="{{ route('managed-website.preview.shop', ['tenant' => $site->tenant->slug]) }}" class="rounded-lg px-4 py-2 text-sm font-semibold text-emerald-800 hover:bg-emerald-50">Preview shop</a>@endif
    @unless($trialCatalog ?? false)
    @php($inboxTenant = $site->tenant ?? request()->attributes->get('current_tenant'))
    @if(Route::has('managed-website.inbox.index') && $inboxTenant && app(\App\Services\ManagedWebsite\WebsiteInbox::class)->enabled($inboxTenant))
        <a href="{{ route('managed-website.inbox.index', ['tenant' => $inboxTenant->slug]) }}" @if(request()->routeIs('managed-website.inbox.*')) aria-current="page" @endif class="rounded-lg px-4 py-2 text-sm font-semibold {{ request()->routeIs('managed-website.inbox.*') ? 'bg-zinc-900 text-white' : 'text-zinc-600 hover:bg-zinc-100' }}">Inbox</a>
    @endif
    @if(isset($site) && app(\App\Services\ManagedWebsite\WebsiteQuoteOrderService::class)->enabledFor($site->tenant))
    <a href="{{ route('managed-website.invoices.index', $menuScope) }}" @if(request()->routeIs('managed-website.invoices.*')) aria-current="page" @endif class="rounded-lg px-4 py-2 text-sm font-semibold {{ request()->routeIs('managed-website.invoices.*') ? 'bg-zinc-900 text-white' : 'text-zinc-600 hover:bg-zinc-100' }}">Quotes & invoices</a>
    @endif
    @if(isset($site) && isset(config('studio_distribution.feeds')[$site->tenant_id]) && app(\App\Services\Marketing\Desk\MarketingDeskAccess::class)->available($site->tenant_id))
    <a href="{{ route('studio.distribution.index') }}" class="rounded-lg px-4 py-2 text-sm font-semibold">Episode distribution</a>
    @endif
    @if(config('marketplace.enabled') && config('marketplace.host') && ($canEdit ?? false))
    <a href="https://{{ config('marketplace.host') }}/sell" class="rounded-lg px-4 py-2 text-sm font-semibold text-emerald-800">Sell on Markets and Makers</a>
    @endif
    @endunless
    @endif
</nav>
</div>
@if(($trialCatalog ?? false) && $site->exists && !request()->routeIs('managed-website.index'))
    <details class="eb-catalog-limits" @unless($canEdit) open @endunless>
        <summary>Private catalog · Trial limits</summary>
        <p>{{ $canEdit ? '25 products, 5 collections and 10 shared photos.' : 'Your trial has ended. Your saved drafts are available to preview.' }}</p>
        <a class="font-semibold underline" href="{{ route('self-service.purchase', ['tenant' => $site->tenant->slug]) }}#activate-plan">Activate plan</a>
    </details>
@endif
