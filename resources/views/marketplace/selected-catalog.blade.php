@extends('marketplace.management-layout', ['consoleRole'=>'maker', 'consoleTab'=>'catalog', 'consoleContext'=>$maker->name, 'consoleBase'=>'/maker/'.$maker->id])
@section('title', 'Connected store products')
@section('content')

<div class="ms-catalog">
    @if($page)
        @include('marketplace.partials.catalog-collections')
        <details class="ms-config" @if(request('selected') || request('payments') || $errors->any()) open @endif>
            <summary>Shopify settings</summary>
    @endif
    <header class="ms-heading">
        <h1>Shopify</h1>
        <a class="button compact secondary" href="{{ route('marketplace.public.maker', ['slug'=>$maker->slug, 'section'=>'products', 'visitor'=>1]) }}">View my shop</a>
    </header>
    @php
        $liveInstallations = \App\Models\Marketplace\Setting::find(1)?->readiness['live_shopify_installations'] ?? [];
        $wallets = collect($walletOptions)->keyBy('id');
        $agreements = \App\Services\Marketplace\ChannelAgreement::receipts($maker->id)->get();
    @endphp
    @if(request('payments') && ! $walletOptions)
        <p class="ms-status" id="shop-pay">To set up Shop Pay, connect Shopify and sign in as the store owner.</p>
    @endif
    @foreach($direct as $connection)
    @if(app(\App\Services\Marketplace\EvergroveChannelInstallation::class)->state($connection->payload['domain']) === 'agreement_required')
        <section class="ms-status">
            <h2>Review your store agreement</h2>
            <p>Shopify updates are paused. The owner who connected this shop can resume them here. Billing and checkout stay unchanged.</p>
            <form method="post" class="stack" action="{{ route('marketplace.public.channel.renew', [$maker->id, $connection->id]) }}">@csrf
                @include('marketplace.partials.channel-consent', ['domain' => $connection->payload['domain']])
                <button class="button">Accept and resume updates</button>
            </form>
            <a class="button secondary compact" href="https://admin.shopify.com/store/{{ Str::before($connection->payload['domain'], '.') }}/apps/{{ config('evergrove_channel.client_id') }}">Manage connection in Shopify</a>
        </section>
        @continue
    @endif
    @php
        $adminUrl = 'https://admin.shopify.com/store/'.Str::before($connection->payload['domain'], '.');
    @endphp
    <section class="ms-connected">
        <div class="ms-store-header">
            <h2>{{ $connection->payload['domain'] }}</h2>
            <span class="ms-connected-label">Catalog connected</span>
        </div>
        <div class="ms-store-actions">
            <a class="button" href="{{ route('marketplace.public.bring', ['id'=>$maker->id, 'store'=>$connection->id]) }}">Choose products</a>
            <a class="button compact secondary" href="{{ $adminUrl }}/products">Edit in Shopify</a>
        </div>
        @include('marketplace.partials.shopify-checkout-status', [
            'installationId' => $connection->id,
            'sandbox' => ($connection->payload['mode'] ?? null) === 'test',
        ])
        @if($wallets->has($connection->id))
            @include('marketplace.partials.shop-pay-option', ['option' => $wallets->get($connection->id), 'showDomain' => false])
        @endif
    </section>
    @endforeach

    @if($direct->isEmpty() || $page)
        <section class="ms-status">
            <div class="ms-line">
                <div><h2>{{ $domain ?: 'Link your store' }}</h2>
                    <p>{{ $page ? 'Choose what to share.' : (!$maker->tenant_id ? 'Sign in to Shopify to link your store to this maker page.' : $state) }}</p>
                </div>
                @if($page)<strong class="ms-ok">Catalog connected</strong>@endif
            </div>
            @if($direct->isEmpty() || $page)
                @if($channel === 'connected')
                    <p class="ms-channel"><strong>Sales channel connected</strong></p>
                    @php
                        $retailInstall = \App\Services\Marketplace\StoreOrderChannels::connections($maker)
                            ->first(fn ($row) => $row->kind === 'mm_hosted_store_install' && ($row->payload['domain'] ?? null) === $domain);
                    @endphp
                    @include('marketplace.partials.shopify-checkout-status', [
                        'installationId' => $retailInstall?->id,
                        'sandbox' => ($retailInstall?->payload['mode'] ?? null) === 'test',
                    ])
                @elseif(app(\App\Services\Marketplace\EvergroveChannelInstallation::class)->enabled())
                    <details class="ms-channel" @if(in_array($channel,['prepared','expired','agreement_required'], true) || !$domain || $channel === 'unlinked') open @endif>
                        <summary>Shopify sales channel <span>{{ match ($channel) { 'prepared'=>'Waiting for Shopify', 'expired'=>'Request expired', 'unavailable'=>'Check store access', default=>'Set up' } }}</span></summary>
                        @if(!$maker->tenant_id)
                            <p>Check the store name in Shopify, then tap Connect my maker profile in Markets &amp; Makers.</p>
                            <a class="button" href="https://admin.shopify.com/">Open Shopify</a>
                        @elseif(!$domain || $channel === 'unavailable')
                            <p>Check your retail store under <a class="text-link" href="{{ route('marketplace.public.maker.dashboard',['id'=>$maker->id,'tab'=>'connection']) }}">Everbranch connection</a>.</p>
                        @else
                            @if($channel === 'agreement_required')
                                <p>Review the merchant data agreement to resume Shopify updates.</p>
                            @elseif($channel === 'prepared')
                                <p>Finish approval in Shopify, then <a class="text-link" href="{{ route('marketplace.public.selected-catalog',$maker->id) }}">check connection</a>. If a fresh link fails, the app publisher needs to check availability for this store.</p>
                            @elseif($channel === 'expired')
                                <p>The 30-minute approval window ended. Start a new request while signed into the store above.</p>
                            @else
                                <p>Approve access in Shopify. Checkout has separate terms.</p>
                            @endif
                            <form class="ms-approve" method="post" action="{{ route('marketplace.public.channel.prepare', $maker->id) }}">@csrf
                                @include('marketplace.partials.channel-consent')
                                <button class="button secondary" type="submit" name="connect" value="1" aria-label="{{ in_array($channel,['prepared','expired'],true) ? 'Retry in Shopify' : 'Connect Shopify' }}">
                                    @include('marketplace.partials.shopify-label', ['verb' => in_array($channel,['prepared','expired'],true) ? 'Retry in' : 'Connect'])
                                </button>
                            </form>
                        @endif
                    </details>
                @endif
            @endif
        </section>
    @endif
    @foreach($wallets->except($direct->modelKeys()) as $option)
        @include('marketplace.partials.shop-pay-option', ['showDomain' => $option['domain'] !== $domain])
    @endforeach
    @if($agreements->isNotEmpty())
        <details class="ms-setting ms-agreements">
            <summary>Agreement receipts</summary>
            @foreach($agreements as $receipt)
                <a class="button compact secondary" href="{{ route('marketplace.public.channel.agreement-receipt', [$maker->id, $receipt->uuid]) }}">
                    {{ $receipt->payload['domain'] }} · {{ $receipt->created_at->format('M j, Y') }}
                </a>
            @endforeach
        </details>
    @endif
    @if($selected->total() || (!$page && $direct->isEmpty()))
    <details class="ms-group" @if(request()->has('selected') || (!$page && $direct->isEmpty())) open @endif>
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
                    <label class="form-choice"><input type="checkbox" name="accept" value="1" required>
                        <span>I accept {{ $prices[$maker->hasRetailFeeBenefit() ? 'retail' : 'standard'] }} commission on net merchandise for this option.
                            <small>{{ $prices['standard'] }} standard or {{ $prices['retail'] }} with verified Retail. Refunded merchandise reduces commission. Shopify pays my store and my processor charges card fees separately. No per-item or additional marketplace processing fee applies.</small>
                        </span>
                    </label>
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
                <label class="form-choice"><input type="checkbox" name="updates" value="1" required>
                    <span>Allow product and stock updates<small>Shopify will notify Markets &amp; Makers when details change.</small></span>
                </label>
                <button class="button compact secondary">Enable or verify updates</button>
            </form>
        @endif
    </details>

    @endif
    @if(!$page && request('collection'))
        <a class="text-link" href="{{ route('marketplace.public.selected-catalog', $maker->id) }}">Return to catalog</a>
    @endif
    @if($page)
        </details>
        <section class="ms-list" data-static-chooser aria-labelledby="ms-title">
            @php
                $catalogUrl = route('marketplace.public.selected-catalog', $maker->id);
                $groupUrl = fn ($params) => $catalogUrl.'?'.http_build_query($params).'#ms-choose';
                $collectionId = request('collection');
                $wholeGroup = $collectionId && !request('after') && !$page['next'] && !$page['oversize'];
            @endphp
            <div id="ms-choose">
                <h2 id="ms-title">Choose what you share</h2>
                @if($page['groups'] || $collectionId)
                    <details class="ms-collections" @if(!$collectionId) open @endif>
                        <summary>Shopify collections <span>{{ $collectionId ? 'Change collection' : 'Browse by collection' }}</span></summary>
                        <input type="search" data-group-search placeholder="Find a collection" aria-label="Find a collection" hidden>
                        <nav aria-label="Shopify collections" class="ms-pick-groups">
                            @foreach($page['groups'] as $group)
                                @continue(($group['productsCount']['count'] ?? null) === 0)
                                <a href="{{ $groupUrl(['collection'=>$group['legacyResourceId']]) }}" @if((string)$group['legacyResourceId'] === $collectionId) aria-current="page" @endif>
                                    <strong>{{ $group['title'] }}</strong>
                                    @isset($group['productsCount']['count'])<small>{{ $group['productsCount']['count'] }} {{ Str::plural('product', $group['productsCount']['count']) }} in Shopify</small>@endisset
                                </a>
                            @endforeach
                        </nav>
                        <p hidden data-no-groups role="status">No matching collections here.</p>
                    </details>
                @endif
                <div class="ms-line">
                    <h3>{{ $page['title'] ?: 'Your catalog' }}</h3>
                    @if($collectionId)<a class="text-link" href="{{ $catalogUrl }}#ms-choose">All products</a>@endif
                </div>
                <input hidden data-catalog-search type="search" aria-label="Filter this page" placeholder="Find a product or size on this page">
                @if($collectionId)
                    <p>{{ $page['variants']->count() }} published options {{ $wholeGroup ? 'in this collection' : 'on this page' }} · {{ count($shared) }} already selected. New additions stay private.</p>
                @else
                    <p>Only checked products will be shared, with their photos, prices and availability.</p>
                @endif
            </div>
            <form method="post" data-selection action="{{ route('marketplace.public.selected-catalog.select', $maker->id) }}" autocomplete="off">@csrf
            <input type="hidden" name="catalog_page" value="{{ $domain }}">
            <input type="hidden" name="after" value="{{ request('after') }}">
            @if($collectionId)
                <input type="hidden" name="collection" value="{{ $collectionId }}">
                <input type="hidden" name="preview" value="{{ $page['review'] }}">
            @endif
            @if(!$collectionId && $page['variants']->count() > 24)
                <input type="hidden" name="reviews[]" value="{{ $page['review'] }}">
                <label class="ms-approve-group form-choice"><input type="checkbox" name="confirm_collection" value="1" required><span>I reviewed the selected options.</span></label>
            @endif
            <button type="button" class="ms-all" data-whole-group="{{ $wholeGroup ? 1 : 0 }}" data-select-matching role="checkbox" aria-checked="false" hidden>
                <span>{{ $wholeGroup ? 'Select entire collection' : 'Select all shown on this page' }}</span>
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
                    <strong hidden data-selection-count aria-live="polite">0 selected</strong>
                    <button class="button secondary" type="button" data-review-selection hidden>Review selection</button>
                    @if($collectionId)
                        <button class="button" type="button" data-review-group hidden>Review choices</button>
                    @else
                        <button class="button" name="share" value="1">Share checked products</button>
                    @endif
                </div>
                @if($collectionId)
                    <dialog data-share-dialog class="ms-share-dialog" aria-labelledby="ms-confirm-title">
                        <h2 id="ms-confirm-title">Share <span data-final-count></span>?</h2>
                        <p>Only these options will appear on your maker page. You can remove them later.</p>
                        <ul tabindex="0" aria-label="Options to share"></ul>
                        <label class="ms-approve-group form-choice"><input type="checkbox" name="confirm_collection" value="1" disabled><span>I reviewed these options.</span></label>
                        <div class="ms-line">
                            <button type="button" class="button secondary" data-edit-group>Keep editing</button>
                            <button class="button" name="share" value="1">Share checked products</button>
                        </div>
                    </dialog>
                    <noscript>
                        <label class="ms-approve-group form-choice"><input type="checkbox" name="confirm_collection" value="1" required><span>I reviewed the selected options.</span></label>
                        <button class="button" name="share" value="1">Share checked products</button>
                    </noscript>
                @endif
            @endif
            </form>
            <nav class="ms-links" aria-label="Catalog pages">
                @if(request('after'))<a href="{{ $groupUrl(['collection'=>$collectionId]) }}">First page</a>@endif
                @if($page['next'])<a href="{{ $groupUrl(['collection'=>$collectionId, 'after'=>$page['next']]) }}">Next products</a>@endif
            </nav>
        </section>
    @endif
    @if($page || $direct->isNotEmpty())<details class="ms-setting"><summary>Store tools</summary>@endif
    <nav class="ms-links" aria-label="Store tools">
        <a href="{{ route('marketplace.public.maker.setup', $maker->id) }}">Seller setup</a>
        <a href="{{ route('marketplace.public.bring', $maker->id) }}">Bring your shop</a>
        <a href="{{ route('marketplace.public.channel.statement', $maker->id) }}">Shopify sales and commissions</a>
    </nav>
    @if($page || $direct->isNotEmpty())</details>@endif
</div>
@endsection
