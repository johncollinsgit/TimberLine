<details class="ms-wallet ms-setting" id="{{ $option['id'] === $walletOptions[0]['id'] ? 'shop-pay' : 'shop-pay-'.$option['id'] }}"
    @if(request('payments') || $errors->hasAny(['shop_pay', 'revision', 'enabled'])) open @endif>
    <summary>
        <span>Shop Pay @if($showDomain)<small>{{ $option['domain'] }}</small>@endif</span>
        <span class="ms-switch-state">{{ $option['enabled'] ? 'Selected' : 'Off' }}</span>
    </summary>
    <p>This preference applies only to eligible Shopify checkouts.</p>
    <form class="ms-wallet-actions" method="post" action="{{ route('marketplace.public.selected-catalog.shop-pay', [$maker->id, $option['id']]) }}">
        @csrf
        <input type="hidden" name="revision" value="{{ $option['revision'] }}">
        <button class="button secondary" name="enabled" value="{{ $option['enabled'] ? 0 : 1 }}">{{ $option['enabled'] ? 'Hide Shop Pay' : 'Enable Shop Pay' }}</button>
        <a class="button secondary compact" href="https://admin.shopify.com/store/{{ Str::before($option['domain'], '.') }}/settings/payments" target="_blank" rel="noopener noreferrer">Shopify Payments</a>
    </form>
</details>
