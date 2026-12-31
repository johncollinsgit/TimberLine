<div class="bag-return">
    <section class="panel bag-return-empty" aria-labelledby="empty-bag-title">
        <div class="bag-return-header">
            <h2 id="empty-bag-title">Your bag is empty.</h2>
            <div class="bag-return-actions">
                <a class="button" href="{{ route('marketplace.public.shop') }}">Explore the goods</a>
                @if($returningShopper && $savedFinds->isEmpty())
                    <a class="button secondary" href="{{ route('marketplace.public.account.favorites', ['view' => 'saved']) }}">View all saved</a>
                @endif
            </div>
        </div>
    </section>
    @if($savedFinds->isEmpty() && !$recentMaker)
        @php($availableCrafts = app(\App\Services\Marketplace\MarketplaceShopCategories::class)->menu($identity ?? null)->take(4))
        @if($availableCrafts->isNotEmpty())
        <nav aria-label="Browse collections" class="bag-collections">
            @foreach($availableCrafts as $slug => $craft)
                <a href="{{ route('marketplace.public.shop.category', $slug) }}">
                    <img src="{{ $craft['photo'] ?: '/images/marketplace/welcome/market.webp' }}" alt="" width="240" height="158">
                    {{ $craft['name'] }}
                </a>
            @endforeach
        </nav>
        @endif
    @endif
    @if($savedFinds->isNotEmpty())
        <section class="panel" aria-labelledby="bag-saved-title">
            <div class="bag-return-header">
                <h2 id="bag-saved-title">Saved for later</h2>
                <a class="link" href="{{ route('marketplace.public.account.favorites', ['view' => 'saved']) }}">View all saved</a>
            </div>
            <div class="bag-saved-list">
                @foreach($savedFinds as $find)
                    <a class="bag-saved-card" href="{{ $find['url'] }}">
                        @if($find['photo'])<img src="{{ $find['photo'] }}" width="56" height="56" alt="">@endif
                        <div>
                            <strong>{{ $find['title'] }}</strong>
                            <small>{{ $find['maker'] }}@if($find['option']) · {{ $find['option'] }}@endif</small>
                            @if(isset($find['price']))<span>${{ number_format($find['price'] / 100, 2) }}</span>@endif
                        </div>
                    </a>
                @endforeach
            </div>
        </section>
    @endif
    @if($recentMaker)
        <section class="panel" aria-labelledby="bag-recent-title">
            <div class="bag-return-header">
                <h2 id="bag-recent-title">From a past order</h2>
                <a class="link" href="{{ route('marketplace.public.maker', $recentMaker->slug) }}">Shop {{ $recentMaker->name }} again</a>
            </div>
        </section>
    @endif
</div>
