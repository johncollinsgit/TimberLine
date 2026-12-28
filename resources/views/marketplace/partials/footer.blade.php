<footer class="site-footer market-footer">
    @if($basketPreview ?? false)
    <a class="footer-home" href="{{ $homeHref }}" aria-label="{{ $marketBrand::spoken() }} home" data-member-home>
        <img src="{{ $marketBrand::mark() }}" alt="" width="30" height="30" loading="lazy">
        <span>{{ $marketBrand::name() }}</span>
    </a>
    <span class="basket-endorsement"><img src="/brand/everbranch-mark.png" alt="" width="24" height="24"> Powered by Everbranch</span>
    @else
    <a class="footer-home" href="{{ $homeHref }}" aria-label="Markets & Makers home" data-member-home>
        <img src="/images/marketplace/markets-makers-mark.png" alt="" width="26" height="26" loading="lazy">
        <span>© {{ date('Y') }} <span>Markets &amp; Makers</span></span>
    </a>
    @endif
    <a class="footer-help" href="{{ $marketRoot }}/help">Help</a>
    <details class="footer-menu" data-footer-menu>
        <summary>More
            <svg aria-hidden="true" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 15 6-6 6 6"/></svg>
        </summary>
        <nav aria-label="Footer">
            <div>
                <a href="{{ $marketRoot }}/our-story" @if(request()->routeIs('marketplace.public.our-story')) aria-current="page" @endif>Our Story</a>
                <a href="{{ $marketRoot }}/makers">Meet the makers</a>
                <a href="{{ $marketRoot }}/get-app">Get the app</a>
                <a href="{{ $marketRoot }}/account/orders">Your orders</a>
                <a href="{{ $marketRoot }}/policies/shipping">Shipping &amp; pickup</a>
                <a href="{{ $marketRoot }}/policies/return">Returns</a>
                <a href="{{ $marketRoot }}/policies/privacy">Privacy</a>
            </div>
            <div>
                <a href="{{ $marketRoot }}/sell">Sell with us</a>
                <a href="{{ $marketRoot }}/invite">Invite a maker</a>
                <a href="{{ $marketRoot }}/invite/market">Invite an organizer</a>
                <a href="{{ $marketRoot }}/seller-fees">Selling fees</a>
                <a href="{{ $marketRoot }}/advertising">Advertise</a>
            </div>
            <a class="market-credit" href="https://evergrovesoftware.com/">{{ ($basketPreview ?? false) ? 'Evergrove Software LLC' : 'by Evergrove Software' }}</a>
        </nav>
    </details>
</footer>
