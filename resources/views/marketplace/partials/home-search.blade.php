<form class="home-search" action="{{ route('marketplace.public.home') }}" role="search">
    <input type="search" name="find" maxlength="100" value="{{ $term }}" aria-label="Search products, makers, markets and videos" placeholder="{{ ($phone ?? false) ? 'Search '.\App\Services\Marketplace\MarketplaceBrand::name() : 'Search products, makers, markets and videos' }}">
    <button type="submit" aria-label="Search">@include('marketplace.partials.icon', ['name' => 'search'])</button>
</form>
