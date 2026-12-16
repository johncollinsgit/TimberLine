@php
    $rates = \App\Services\Marketplace\MarketplaceRates::labels();
    $market = 'https://'.(config('marketplace.host') ?: 'marketsandmakers.com');
    $workspace = $profile ? $market.'/maker/'.$profile['id'] : $market.'/account';
    $connected = $state === 'connected' && $profile;
@endphp
<section class="account" aria-label="Markets & Makers account">
    <header>
        <img src="/images/marketplace/markets-makers-wordmark.png?v=tent" alt="Markets &amp; Makers" width="178" height="60">
        <span class="status">{{ $connected ? 'Shop connected' : ($state === 'prepared' ? 'Awaiting approval' : 'Setup') }}</span>
    </header>
    <div class="identity">
        <h1 tabindex="-1">{{ $connected ? $profile['name'] : match($state) {
            'prepared' => 'Confirm your shop',
            'expired' => 'Request expired',
            'renewal_required' => 'Reconnect your shop',
            'review' => 'Check your maker profile',
            'revoked' => 'Shop disconnected',
            default => 'Connect your shop'
        } }}</h1>
        <p class="domain">{{ $shop }}</p>
    </div>
    @if($connected)
        @if($sandbox)
            <s-banner tone="info">Development store · Test orders only. {{ $visible ? 'No real payments or payouts.' : 'Choose a product to get started.' }}</s-banner>
        @elseif(!$direct && $visible && config('evergrove_channel.paid_enabled'))
            <s-banner tone="info">Maker approved · Check individual products for checkout availability.</s-banner>
        @else
            <s-banner tone="info">Maker approved · {{ $checkoutSelected ? 'Check individual products for checkout availability.' : 'Checkout is off. '.($visible ? 'Review seller setup to continue.' : 'Choose a product to get started.') }}</s-banner>
        @endif
    @elseif($state === 'prepared' && $profile)
        <p>Link this store to <strong>{{ $profile['name'] }}</strong>. You choose what appears on your maker page. Connecting won’t turn on paid checkout.</p>
        <button class="primary" id="connect" type="button">Confirm connection</button>
    @elseif($state === 'review')
        <s-banner tone="warning">An approved maker profile is required. Check your profile status in Markets &amp; Makers.</s-banner>
        <a class="primary" target="_top" href="{{ $market }}/account">Review my account</a>
    @else
        @if($state === 'expired')
            <s-banner tone="warning">The 30-minute approval window ended. Start a new request for this shop.</s-banner>
        @elseif($state === 'renewal_required')
            <s-banner tone="warning">Shopify access needs to be renewed. Sign in as the owner of the linked maker profile.</s-banner>
        @elseif($state === 'revoked' && !$direct)
            <p>Open your maker workspace and start a new request from your Shopify catalog.</p>
        @else
            <p>Sign in and choose your approved maker profile. Then come back to Shopify to confirm. You decide which products to share.</p>
        @endif
        @if($state === 'revoked' && !$direct)
            <a class="primary" href="{{ $market }}/account" target="_top">Open maker workspace</a>
        @else
            <button id="start" class="primary" type="button" disabled>Preparing secure link…</button>
            <a id="continue" class="primary" hidden target="_top" rel="noreferrer">{{ $state === 'expired' ? 'Start a new request' : 'Connect my maker profile' }}</a>
        @endif
    @endif
</section>
@if($connected)
    <div class="cards">
        <s-section>
            <div class="content">
                <h2>Products</h2>
                <div class="measure"><span>Published to this channel</span><strong id="published" role="status">Checking…</strong></div>
                <div class="measure"><span>Visible on your page</span><strong>{{ $visible }}</strong></div>
                <div id="publish-error" hidden><p>Couldn’t verify the published count. Check this channel in Shopify Products.</p><button id="refresh" type="button">Check again</button></div>
                <p>{{ $direct ? 'Publish products to Markets & Makers in Shopify, then choose the options to share.' : 'Check the products you want on your maker page. Publish them to this channel in Shopify for checkout.' }}</p>
                <a class="primary" href="{{ $workspace.($direct ? '/bring' : '/store-catalog') }}" target="_blank" rel="noopener">Choose products</a>
                <a class="quiet" href="shopify://admin/products" target="_top">Manage Shopify products</a>
            </div>
        </s-section>
        <s-section>
            <div class="content">
                <h2>Checkout &amp; earnings</h2>
                <div class="measure"><span>Marketplace commission</span><strong>{{ $rates[$profile['retail'] ? 'retail' : 'standard'] }}</strong></div>
                <p>Shopify pays your store. Your processor charges card fees separately. Commission applies to merchandise after refunds, excluding shipping and tax.</p>
                <a class="secondary" href="{{ $workspace }}/launch" target="_blank" rel="noopener">Review seller setup</a>
                <a class="quiet" href="{{ $workspace }}/channel-orders" target="_blank" rel="noopener">Sales &amp; commissions</a>
                @if(config('evergrove_channel.paid_enabled'))
                    <a class="quiet" href="https://admin.shopify.com/store/{{ Str::before($shop, '.') }}/charges/{{ config('evergrove_channel.handle') }}/pricing_plans" target="_top">Review Shopify billing</a>
                @endif
            </div>
        </s-section>
    </div>
@else
    <p class="fees">Commission is {{ $rates['standard'] }} on merchandise or {{ $rates['retail'] }} with verified Retail. Your processor charges card fees separately. Paid checkout requires a separate agreement.</p>
@endif
<footer>
    @if($connected)
        <a target="_blank" rel="noopener" href="{{ $market }}/makers/{{ $profile['slug'] }}?section=products&amp;visitor=1">View my shop</a>
    @else
        <a target="_blank" rel="noopener" href="{{ $market }}">Explore Markets &amp; Makers</a>
    @endif
    <a target="_blank" rel="noopener" href="{{ $market }}/seller-fees">Selling terms &amp; fees</a>
    @if($connected)
        <details>
            <summary>Connection settings</summary>
            <p>To disconnect, select Markets &amp; Makers in Shopify settings and confirm the uninstall there. This stops new orders through this connection. Existing orders still need fulfillment.</p>
            <a href="shopify://admin/settings/apps" target="_top">Manage connection in Shopify</a>
        </details>
    @endif
</footer>
