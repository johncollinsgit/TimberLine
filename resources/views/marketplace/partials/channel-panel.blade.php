@php
    $rates = \App\Services\Marketplace\MarketplaceRates::labels();
    $market = 'https://'.(config('marketplace.host') ?: 'marketsandmakers.com');
    $workspace = $profile ? $market.'/maker/'.$profile['id'] : $market.'/account';
    $connected = $state === 'connected' && $profile;
    $pickerUrl = $workspace.($direct ? '/bring'.(!empty($storeId) ? '?store='.$storeId : '') : '/store-catalog');
@endphp
<s-section heading="Markets &amp; Makers account">
    <s-stack direction="inline" gap="base" alignItems="center">
        <s-badge tone="{{ $connected ? 'success' : 'info' }}">{{ $connected ? 'Shop connected' : match ($state) {
            'preview' => 'Private catalog', 'prepared' => 'Ready to confirm', 'pending' => 'Pending review',
            'agreement_required', 'renewal_required' => 'Paused', 'revoked' => 'Disconnected', default => 'Setup',
        } }}</s-badge>
    </s-stack>
    <div class="identity">
        <h1 tabindex="-1">{{ $connected ? $profile['name'] : match($state) {
            'preview' => 'Choose products for your shop',
            'prepared' => 'Confirm your shop',
            'expired' => 'Request expired',
            'renewal_required' => 'Reconnect your shop',
            'review' => 'Check your maker profile',
            'pending' => 'Maker application in review',
            'revoked' => 'Shop disconnected',
            default => 'Connect your shop'
        } }}</h1>
        <p class="domain">{{ $shop }}</p>
    </div>
    @if(in_array($state, [null, 'preview', 'connected', 'expired', 'revoked'], true))
        <s-button id="maker-login">Sign in and import products</s-button>
        <a id="maker-login-next" target="_top" rel="noreferrer" hidden>Continue to Markets &amp; Makers</a>
    @endif
    @if(!$connected && empty($privatePreview))
        <s-banner tone="info" heading="Who can connect">
            Your Shopify store needs an active US market and USD as its store currency. You can prepare products privately while we review your maker profile.
        </s-banner>
    @endif
    @if($connected)
        @if($sandbox)
            <s-banner tone="info">Development store · Test orders only. {{ !$visible ? 'Choose a product to get started.' : ($reviewCheckout ? 'Use a Shopify test payment method.' : 'Preview your shared products.') }}</s-banner>
        @elseif(!$direct && $visible && config('evergrove_channel.paid_enabled'))
            <s-banner tone="info">Maker approved · Check individual products for checkout availability.</s-banner>
        @else
            <s-banner tone="info">Maker approved · {{ $checkoutSelected ? 'Check individual products for checkout availability.' : 'Checkout is off. '.($visible ? 'Review seller setup to continue.' : 'Choose a product to get started.') }}</s-banner>
        @endif
        <s-stack direction="inline" gap="base">
            @if(!$direct || $visible)
                <s-button id="public-shop" href="{{ $market }}/makers/{{ $profile['slug'] }}?section=products&amp;visitor=1" target="_blank">View my shop</s-button>
            @endif
            @if(!empty($disconnectUrl))
                <s-button href="{{ $disconnectUrl }}" target="_blank">Disconnect maker account</s-button>
            @endif
            <s-link href="shopify://admin/settings/apps" target="_top">Manage connection in Shopify</s-link>
        </s-stack>
    @elseif($state === 'preview' && !empty($makerId))
        <s-banner tone="info">Select Markets &amp; Makers under Publishing in Shopify Products. Your selection stays private until you share it after approval.</s-banner>
        <s-button variant="primary" target="_blank" id="private-picker" href="{{ $market }}/maker/{{ $makerId }}/bring{{ !empty($storeId) ? '?store='.$storeId : '' }}">Choose products</s-button>
        <s-button target="_blank" href="{{ $market }}/maker/{{ $makerId }}">Back to my shop</s-button>
        @if(!empty($disconnectUrl))
            <s-button target="_blank" href="{{ $disconnectUrl }}">Disconnect maker account</s-button>
        @endif
    @elseif($state === 'prepared' && !empty($privatePreview))
        <p>Connect your catalog for a private preview. Products and inventory stay hidden from shoppers.</p>
        <s-button variant="primary" id="connect">Confirm and choose products</s-button>
    @elseif($state === 'prepared' && $profile)
        <p>Link this store to <strong>{{ $profile['name'] }}</strong>. You choose what appears on your maker page. Connecting won’t turn on paid checkout.</p>
        <s-button variant="primary" id="connect">Confirm connection</s-button>
    @elseif(in_array($state, ['review', 'pending'], true))
        @if($state === 'pending')
            <s-banner tone="info">Your application is pending. Product publishing stays paused until Markets &amp; Makers approves your profile. Check your account for updates.</s-banner>
        @else
            <s-banner tone="warning">This maker profile is unavailable for publishing. Check your account for any changes needed before reconnecting.</s-banner>
        @endif
        <s-button variant="primary" target="_top" href="{{ $market }}/account">Review my account</s-button>
    @else
        @if($state === 'agreement_required')
            <s-banner tone="warning">Store access is paused. Sign in as an owner to review the merchant data agreement.</s-banner>
            @if(!empty($disconnectUrl))
                <a href="{{ $disconnectUrl }}" target="_blank" rel="noopener noreferrer">Disconnect maker account</a>
            @endif
        @elseif($state === 'expired')
            <s-banner tone="warning">The 30-minute approval window ended. Start a new request for this shop.</s-banner>
        @elseif($state === 'renewal_required')
            <s-banner tone="warning">Shopify access needs to be renewed. Sign in as the owner of the linked maker profile.</s-banner>
        @elseif($state === 'revoked' && !$direct)
            <p>Open your maker workspace and start a new request from your Shopify catalog.</p>
        @else
            <p>Sign in and choose your maker profile. Then come back to Shopify to confirm. You decide which products to share.</p>
        @endif
        @if($state === 'revoked' && !$direct)
            <s-button variant="primary" href="{{ $market }}/account" target="_top">Open maker workspace</s-button>
        @else
            <s-button id="start" variant="primary" disabled>Preparing secure link…</s-button>
            <span hidden><s-button id="continue" variant="primary" target="_top">{{ $state === 'expired' ? 'Start a new request' : 'Connect my maker profile' }}</s-button></span>
        @endif
    @endif
</s-section>
@if($connected)
    <s-query-container>
    <s-grid gridTemplateColumns="@container (inline-size > 600px) 'minmax(12rem, 1fr) minmax(0, 2fr)', 1fr" gap="large">
        <s-stack gap="small">
            <s-heading>Products</s-heading>
            <s-paragraph color="subdued">{{ $direct ? 'Shopify sends products here when you publish them to this channel. Choose which options to share on your public maker page.' : 'Check the products you want on your maker page. Publish them to this channel in Shopify for checkout.' }}</s-paragraph>
        </s-stack>
        <s-section heading="Publishing">
            <div class="content">
                <div class="measure"><span>Published to this channel</span><strong id="published" role="status">Checking…</strong></div>
                <div class="measure"><span>Shared from this store</span><strong id="shared-count">{{ $visible }}</strong></div>
                <div id="publish-error" hidden>
                    <s-banner tone="warning">Couldn’t load published products. Check this channel in Shopify Products.</s-banner>
                </div>
                <s-banner id="no-products" tone="info" hidden>To publish your first product, select Markets &amp; Makers in the product’s sales channels and save.</s-banner>
                <s-banner id="none-visible" tone="info" hidden>Choose products and confirm sharing to show them on your maker page.</s-banner>
                <ul id="published-products" hidden data-shop="{{ $market }}/shop/store/" aria-label="Products published from this Shopify store"></ul>
                <s-banner id="waiting-for-sync" tone="info" hidden>We’re updating product options from Shopify. Refresh in a moment to check again.</s-banner>
                @if(!empty($publishingIssues))
                    <s-banner tone="warning">
                        {{ $publishingIssueCount === 1 ? '1 product needs attention' : $publishingIssueCount.' products need attention' }}
                        <ul>
                            @foreach($publishingIssues as $productId => $message)
                                <li><s-link target="_top" href="shopify://admin/products/{{ $productId }}">Product #{{ $productId }}</s-link> · {{ $message }}</li>
                            @endforeach
                        </ul>
                        @if($publishingIssueCount > count($publishingIssues))
                            <p>Showing the first {{ count($publishingIssues) }}. Review the remaining products in Shopify.</p>
                        @endif
                    </s-banner>
                @endif
                @if(!empty($feedbackPending))
                    <s-banner tone="info">Shopify hasn’t confirmed all product updates. We’ll retry at the next catalog sync.</s-banner>
                @endif
                <s-stack direction="inline" gap="small">
                    <s-button variant="primary" id="connected-picker" href="{{ $pickerUrl }}" target="_blank">Choose products</s-button>
                    <s-button id="refresh">Refresh products</s-button>
                    <span hidden><s-button id="bulk-edit" target="_blank">Bulk edit published products</s-button></span>
                    <span hidden><s-button id="next-page">Next products</s-button></span>
                    <span hidden><s-button id="first-page">First products</s-button></span>
                    <s-button variant="tertiary" href="shopify://admin/products" target="_top">Manage Shopify products</s-button>
                </s-stack>
            </div>
        </s-section>
    </s-grid>
    </s-query-container>
    <s-query-container>
    <s-grid gridTemplateColumns="@container (inline-size > 600px) 'minmax(12rem, 1fr) minmax(0, 2fr)', 1fr" gap="large">
        <s-stack gap="small">
            <s-heading>Checkout &amp; earnings</s-heading>
            <s-paragraph color="subdued">Your store collects payment, fulfills orders and handles returns. Your processor charges card fees separately.</s-paragraph>
        </s-stack>
        <s-section heading="Sales">
            <div class="content">
                <div class="measure"><span>Marketplace commission</span><strong>{{ $rates[$profile['retail'] ? 'retail' : 'standard'] }}</strong></div>
                <p>No monthly fee. Commission applies to merchandise after refunds, excluding shipping and tax.</p>
                <s-stack direction="inline" gap="small">
                <s-button href="{{ $workspace }}/launch" target="_blank">Review seller setup</s-button>
                <s-button href="{{ $workspace }}/channel-orders" target="_blank">Sales &amp; commissions</s-button>
                @if(config('evergrove_channel.app_id') === '461063225345' || config('evergrove_channel.paid_enabled'))
                    <s-button href="https://admin.shopify.com/store/{{ Str::before($shop, '.') }}/charges/{{ config('evergrove_channel.handle') }}/pricing_plans" target="_top">Review Shopify billing</s-button>
                @endif
                </s-stack>
            </div>
        </s-section>
    </s-grid>
    </s-query-container>
@else
    <p class="fees">Commission is {{ $rates['standard'] }} on merchandise or {{ $rates['retail'] }} with verified Retail. Your processor charges card fees separately. Paid checkout requires a separate agreement.</p>
@endif
<s-section heading="Terms and conditions">
    <s-stack direction="inline" gap="base">
        <s-link target="_blank" href="{{ $market }}/seller-fees">Selling terms &amp; fees</s-link>
        @if($profile)
            <s-link target="_blank" href="{{ $workspace }}?tab=agreements">Your rate agreements</s-link>
        @endif
        <s-link target="_blank" href="{{ $market }}/policies/privacy">Privacy policy</s-link>
    </s-stack>
</s-section>
