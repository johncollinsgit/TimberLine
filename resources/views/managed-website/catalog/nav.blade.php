<nav aria-label="Store management" class="flex flex-wrap gap-2 border-b border-zinc-200 pb-3">
    @if(isset($site))<a class="rounded-lg px-4 py-2 text-sm font-semibold text-zinc-600 hover:bg-zinc-100" href="{{ route('managed-website.index', ['tenant' => $site->tenant->slug]) }}">Website</a>@endif
    @if(!isset($site) || $site->exists)
    @foreach((($trialCatalog ?? false) ? ['products'=>'Products','collections'=>'Collections'] : ['products'=>'Products','collections'=>'Collections','customers'=>'Customers','orders'=>'Orders']) as $entity=>$label)
    <a href="{{ route('managed-website.'.$entity.'.index') }}" class="rounded-lg px-4 py-2 text-sm font-semibold {{ request()->routeIs('managed-website.'.$entity.'.*') ? 'bg-zinc-900 text-white' : 'text-zinc-600 hover:bg-zinc-100' }}" @if(request()->routeIs('managed-website.'.$entity.'.*')) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
    @if($canPreview ?? false)<a href="{{ route('managed-website.preview.shop', ['tenant' => $site->tenant->slug]) }}" class="rounded-lg px-4 py-2 text-sm font-semibold text-emerald-800 hover:bg-emerald-50">Preview shop</a>@endif
    @unless($trialCatalog ?? false)
    @php($inboxTenant = $site->tenant ?? request()->attributes->get('current_tenant'))
    @if(Route::has('managed-website.inbox.index') && $inboxTenant && app(\App\Services\ManagedWebsite\WebsiteInbox::class)->enabled($inboxTenant))
        <a href="{{ route('managed-website.inbox.index', ['tenant' => $inboxTenant->slug]) }}" class="rounded-lg px-4 py-2 text-sm font-semibold {{ request()->routeIs('managed-website.inbox.*') ? 'bg-zinc-900 text-white' : 'text-zinc-600 hover:bg-zinc-100' }}">Inbox</a>
    @endif
    @if(isset($site) && app(\App\Services\ManagedWebsite\WebsiteQuoteOrderService::class)->enabledFor($site->tenant))
    <a href="{{ route('managed-website.invoices.index') }}" class="rounded-lg px-4 py-2 text-sm font-semibold {{ request()->routeIs('managed-website.invoices.*') ? 'bg-zinc-900 text-white' : 'text-zinc-600 hover:bg-zinc-100' }}" @if(request()->routeIs('managed-website.invoices.*')) aria-current="page" @endif>Quotes & invoices</a>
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
@if(($trialCatalog ?? false) && $site->exists)
    <details class="eb-catalog-limits" @unless($canEdit) open @endunless>
        <summary>Private catalog · Trial limits</summary>
        <p>{{ $canEdit ? '25 products, 5 collections and 10 shared photos.' : 'Your trial has ended. Your saved drafts are available to preview.' }}</p>
        <a class="font-semibold underline" href="{{ route('self-service.purchase', ['tenant' => $site->tenant->slug]) }}#activate-plan">Activate plan</a>
    </details>
@endif
