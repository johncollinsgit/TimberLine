@if($identity && config('marketplace.shop_again'))
    <a class="button secondary compact mm-repeat-return" href="{{ route('marketplace.public.account.orders') }}"
        data-repeat-return="{{ \App\Services\Marketplace\ShopAgain::draftOwner($identity) }}" hidden>Back to Shop again</a>
@endif
