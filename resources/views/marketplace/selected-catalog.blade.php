@extends('marketplace.management-layout', ['consoleRole'=>'maker', 'consoleTab'=>'catalog', 'consoleContext'=>$maker->name, 'consoleBase'=>'/maker/'.$maker->id])
@section('title', 'Connected store products')
@section('content')

<div class="ms-catalog">
    <header class="ms-heading">
        <h1>Shopify</h1>
        <a class="text-link" href="{{ route('marketplace.public.maker', ['slug'=>$maker->slug, 'section'=>'products', 'visitor'=>1]) }}">View my shop</a>
    </header>
    @foreach($direct as $connection)
    <section class="ms-status"><h2>Sales channel connected</h2>
        <p>{{ $connection->payload['domain'] }} is connected. Publish products to the channel in Shopify, then choose what to share in Bring your shop. Product details and availability update automatically.</p>
        <a class="button" href="https://admin.shopify.com/store/{{ Str::before($connection->payload['domain'], '.') }}/products">Manage products in Shopify</a>

        @if(config('evergrove_channel.paid_enabled'))
            <a class="text-link" href="https://admin.shopify.com/store/{{ Str::before($connection->payload['domain'], '.') }}/charges/{{ config('evergrove_channel.handle') }}/pricing_plans">Review marketplace billing in Shopify</a>
        @else
            <p>Shoppers can discover your products. Paid checkout opens after marketplace commission billing is verified.</p>
        @endif
    </section>
    @endforeach

    @if($direct->isEmpty() || $page)
        <section class="ms-status">
            <div class="ms-line">
                <div><h2>{{ $domain ?: 'Link your store' }}</h2>
                    <p>{{ $page ? 'Choose products for your maker page.' : (!$maker->tenant_id ? 'Sign in to Shopify to link your store to this maker page.' : $state) }}</p>
                </div>
                @if($page)<strong class="ms-ok">Catalog connected</strong>@endif
            </div>
            @if($direct->isEmpty() || $page)
                @if($channel === 'connected')
                    <p class="ms-channel"><strong>Sales channel connected</strong> · Choose products below and review their commission terms.</p>
                    @if(config('evergrove_channel.paid_enabled'))
                        <a class="text-link" href="https://admin.shopify.com/store/{{ Str::before($domain, '.') }}/charges/{{ config('evergrove_channel.handle') }}/pricing_plans">Review Shopify billing</a>
                    @else
                        <p>Paid checkout is off until Shopify billing is verified.</p>
                    @endif
                @elseif(app(\App\Services\Marketplace\EvergroveChannelInstallation::class)->enabled())
                    <details class="ms-channel" @if(in_array($channel,['prepared','expired'], true) || !$domain || $channel === 'unlinked') open @endif>
                        <summary>Shopify sales channel <span>{{ match ($channel) { 'prepared'=>'Waiting for Shopify', 'expired'=>'Request expired', 'unavailable'=>'Check store access', default=>'Set up' } }}</span></summary>
                        @if(!$maker->tenant_id)
                            <p>Check the store name in Shopify, then tap Connect my maker profile in Markets &amp; Makers.</p>
                            <a class="button" href="https://admin.shopify.com/">Open Shopify</a>
                        @elseif(!$domain || $channel === 'unavailable')
                            <p>Check your retail store under <a class="text-link" href="{{ route('marketplace.public.maker.dashboard',['id'=>$maker->id,'tab'=>'connection']) }}">Everbranch connection</a>.</p>
                        @else
                            @if($channel === 'prepared')
                                <p>Finish approval in Shopify, then <a class="text-link" href="{{ route('marketplace.public.selected-catalog',$maker->id) }}">check connection</a>. If a fresh link fails, the app publisher needs to check availability for this store.</p>
                            @elseif($channel === 'expired')
                                <p>The 30-minute approval window ended. Start a new request while signed into the store above.</p>
                            @else
                                <p>Approve access in Shopify. Checkout has separate terms.</p>
                            @endif
                            <form class="ms-approve" method="post" action="{{ route('marketplace.public.channel.prepare', $maker->id) }}">@csrf
                                <button class="button" type="submit" name="connect" value="1">{{ in_array($channel,['prepared','expired'],true) ? 'Retry in Shopify' : 'Connect Shopify' }}</button>
                            </form>
                        @endif
                    </details>
                @endif
            @endif
        </section>
    @endif
    @if($selected->total() || !$page)
    <details class="ms-group" @if(!$page || request()->has('selected')) open @endif>
        <summary>Shared products &amp; drafts <span>{{ $selected->total() }} {{ Str::plural('variant', $selected->total()) }}</span></summary>
        @php
            $policy = \App\Services\Marketplace\PilotPolicy::current();
            $prices = \App\Services\Marketplace\MarketplaceRates::labels($policy);
        @endphp
        @forelse($selected as $item)
            <div class="ms-shared"><form method="post" action="{{ route('marketplace.public.selected-catalog.remove', [$maker->id, $item->id]) }}">@csrf @method('DELETE')
                <p><strong>{{ $item->title ?: 'Variant '.$item->variant_id }}</strong> {{ $item->snapshot['option'] ?? '' }}
                    · {{ $item->visible && $item->checked_at?->greaterThanOrEqualTo(now()->subHour()) ? 'Shared' : ($item->channel_installation_id && $item->snapshot && !$item->visible ? 'Private' : 'Awaiting source confirmation') }}</p>
                @if(!$item->channel_installation_id)<button class="button compact secondary">Remove variant</button>@endif
            </form>
            @if(in_array($item->shop_domain, $enabledShops, true) && $item->visible && $item->checked_at?->greaterThanOrEqualTo(now()->subHour()))
                @if(in_array($channels->receiptKey($item, $channels::terms($policy)), $receipts, true))
                    <p>Commission terms accepted. <a class="text-link" href="{{ route('marketplace.public.maker.setup',$maker->id) }}">Check seller setup</a></p>
                @else
                <form method="post" action="{{ route('marketplace.public.selected-catalog.fulfillment', [$maker->id, $item->id]) }}">@csrf
                    <input type="hidden" name="terms" value="{{ \App\Services\Marketplace\StoreOrderChannels::terms($policy) }}">
                    <label class="check"><input type="checkbox" name="accept" value="1" required>Shopify pays my store. My processor charges card fees separately. I agree to a {{ $prices[$maker->hasRetailFeeBenefit() ? 'retail' : 'standard'] }} commission on net merchandise for this variant ({{ $prices['standard'] }} standard or {{ $prices['retail'] }} with verified Retail). No per-item fee. Refunded merchandise reduces the commission. No additional marketplace processing charge applies.</label>
                    <button class="button secondary">Accept commission terms</button>
                </form>
                @endif
            @endif
            </div>
        @empty <p>Choose a product from your catalog to share it here.</p>
        @endforelse
        {{ $selected->links() }}
        @if($selected->total() && $direct->isEmpty())
            <form method="post" action="{{ route('marketplace.public.selected-catalog.updates', $maker->id) }}">@csrf
                <label class="check"><input type="checkbox" name="updates" value="1" required>Allow this Shopify store to notify Markets &amp; Makers when product or stock details change.</label>
                <button class="button compact secondary">Enable or verify updates</button>
            </form>
        @endif
    </details>

    @endif
    @if($page)
        <section class="ms-list" aria-labelledby="ms-title">
            <div class="ms-line">
                <h2 id="ms-title">Your catalog</h2>
                <input hidden data-catalog-search type="search" aria-label="Filter this page" placeholder="Filter this page">
            </div>
            <p>Only checked products will be shared, with their photos, prices and availability.</p>
            <form method="post" data-selection action="{{ route('marketplace.public.selected-catalog.select', $maker->id) }}" autocomplete="off">@csrf
            <input type="hidden" name="catalog_page" value="{{ $domain }}">
            <input type="hidden" name="after" value="{{ request('after') }}">
            <button type="button" class="ms-all" data-select-matching role="checkbox" aria-checked="false" hidden>
                <span>Select all shown on this page</span>
                <svg width="25" height="25" viewBox="0 0 24 24" aria-hidden="true">
                    <rect x="1" y="1" width="22" height="22" rx="4"/>
                    <path class="ms-tick" d="m6 12 4 4 8-9"/>
                    <path class="ms-mixed" d="M6 12h12"/>
                </svg>
            </button>
            @forelse($page['variants'] as $variant)
                @php
                    $title = $variant['product']['title'];
                    $option = $variant['title'] === 'Default Title' ? '' : $variant['title'];
                    $photo = data_get($variant,'product.featuredMedia.image.url');
                @endphp
                <label class="ms-product" data-catalog-item>
                    @if($photo)<img src="{{ $photo }}" alt="" loading="lazy" width="64" height="64">@else<span class="ms-initial" aria-hidden="true">{{ Str::upper(Str::substr($title,0,1)) }}</span>@endif
                    <div>
                        <strong>{{ $title }}</strong>
                        <p>@if($option){{ $option }} · @endif&#36;{{ number_format((float)$variant['price'],2) }}@unless($variant['availableForSale']) · Sold out @endunless</p>
                    </div>
                    @if(in_array((string)$variant['legacyResourceId'],$shared,true))
                        <span class="ms-ok">Selected</span>
                    @else
                        <input type="checkbox" name="variants[]" value="{{ $variant['legacyResourceId'] }}" aria-label="Select {{ $title }} {{ $option }}">
                    @endif
                </label>
            @empty <p>No published products on this page.</p>
            @endforelse
            <p hidden data-catalog-empty role="status">No matches on this page. Try another name or clear the filter.</p>
            @if($page['variants']->count() > count($shared))
                <div class="ms-confirm">
                    <button class="button secondary" type="button" data-review-selection hidden>Review selection</button>
                    <strong hidden data-selection-count aria-live="polite">0 selected</strong>
                    <button class="button" name="share" value="1">Share checked products</button>
                </div>
            @endif
            </form>
            <nav class="ms-links" aria-label="Catalog pages">
                @if(request('after'))<a href="{{ route('marketplace.public.selected-catalog', $maker->id) }}">First page</a>@endif
                @if($page['next'])<a href="{{ route('marketplace.public.selected-catalog', ['id'=>$maker->id, 'after'=>$page['next']]) }}">Next products</a>@endif
            </nav>
        </section>
    @endif
    <nav class="ms-links" aria-label="Store tools">
        <a href="{{ route('marketplace.public.maker.setup', $maker->id) }}">Seller setup</a>
        <a href="{{ route('marketplace.public.bring', $maker->id) }}">Bring your shop</a>
        <a href="{{ route('marketplace.public.channel.statement', $maker->id) }}">Shopify sales and commissions</a>
    </nav>
</div>
@endsection
