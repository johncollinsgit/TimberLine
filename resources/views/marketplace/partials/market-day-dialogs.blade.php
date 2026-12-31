<dialog class="day-modal" id="day-tour" aria-label="Market tour">
    <div class="day-heading"><h2>Around the market</h2><button class="day-icon" aria-label="Close" data-day-close>×</button></div>
    <video controls playsinline preload="none" poster="{{ $art }}tour.jpg" data-src="{{ $art }}tour.mp4"></video>
    <a class="day-primary" href="{{ route('marketplace.public.markets') }}">Find a market</a>
</dialog>
@if($market)
    <dialog class="day-modal" id="day-dates" aria-label="Choose a market">
        <div class="day-heading"><h2>Choose a market</h2><button class="day-icon" aria-label="Close" data-day-close>×</button></div>
        @if(!$selectedMarket && count($regions)>1)
            <nav class="day-actions shop-regions" aria-label="Market area">
                @foreach($regions as $key => $label)
                    <a class="{{ $key === $area ? 'day-primary' : 'day-secondary' }}" href="{{ route('marketplace.public.shop',['area'=>$key]) }}#nearby-markets" @if($area === $key) aria-current="true" @endif>{{ $label }}</a>
                @endforeach
            </nav>
        @endif
        <form action="{{ route('marketplace.public.shop.market') }}" method="post">
            @csrf
            @if($dates->count() > 5)
                <input type="search" data-day-filter placeholder="Market or town" aria-label="Filter by market or town">
            @endif
            <div class="day-choices">
                @foreach($dates as $option)
                    <label class="day-choice">
                        <input type="radio" name="market" value="{{ $option->slug }}" required @checked($selectedMarket?->is($option))>
                        <span><strong>{{ $option->name }}</strong>
                            <small>{{ $option->dateLabel() }} {{ $preferred === $option->slug ? '· Default' : '' }}</small>
                            <small>{{ $option->address }}</small>
                        </span>
                    </label>
                @endforeach
                <p hidden data-no-dates>No matching market. <a href="{{ route('marketplace.public.markets') }}">Browse all markets</a></p>
            </div>
            <label class="day-check"><input type="checkbox" name="remember" value="save"><span>Make this my default on this device</span></label>
            <button class="day-primary" data-use-market>Shop this market</button>
            @if($preferred)<button class="day-secondary" name="remember" value="clear">Clear my default</button>@endif
        </form>
    </dialog>
@endif
@if($lineup->isNotEmpty())
    <dialog class="day-modal" id="day-lineup" aria-label="Market lineup">
        <div class="day-heading"><h2>Market lineup</h2><button class="day-icon" aria-label="Close" data-day-close>×</button></div>
        <a class="day-secondary" href="{{ $marketLink }}">{{ $market->name }} · Market details</a>
        @foreach($lineup as $vendor)
            <div class="day-vendor">
                <a href="{{ route('marketplace.public.maker',$vendor->slug) }}">
                    <img src="{{ $vendor->avatarUrl() ?: $marketBrand::mark() }}" alt="" loading="lazy">
                    <span><strong>{{ $vendor->name }}</strong><small>{{ \App\Services\Marketplace\EventBooths::label($vendor->pivot->booth) }}</small></span>
                </a>
                @if($shopIdentity)
                    <form data-day-follow method="post" action="{{ route('marketplace.public.maker.follow',$vendor->slug) }}">
                        @csrf
                        <button class="day-soft" name="following" value="{{ $followed->contains($vendor->id) ? 0 : 1 }}">{{ $followed->contains($vendor->id) ? 'Following' : 'Follow' }}</button>
                    </form>
                @else
                    <a class="day-soft" href="{{ route('marketplace.public.maker',$vendor->slug) }}">View shop</a>
                @endif
            </div>
        @endforeach
        <div role="status" data-follow-message></div>
    </dialog>
@endif
@if(!$selectedMarket && $weekend->isNotEmpty())
    <dialog class="day-modal" id="day-weekend" aria-labelledby="weekend-name">
        <div class="day-heading"><h2 id="weekend-name">{{ $morning->isEmpty() ? 'Weekend picks' : 'Slow mornings' }}</h2><button class="day-icon" aria-label="Close" data-day-close>×</button></div>
        <div class="day-grid">
            @foreach($weekend as $tile)
                <a href="{{ $tile['url'] }}" class="day-item">
                    <img src="{{ $tile['photo'] }}" loading="lazy" alt="">
                    <strong>{{ $tile['title'] }}</strong>
                    <small>{{ $tile['maker']->name }}</small>
                    <b>{{ !empty($tile['from']) ? 'From ' : '' }}&#36;{{ number_format($tile['price']/100,2) }}</b>
                </a>
            @endforeach
        </div>
    </dialog>
@endif
<dialog class="day-modal" id="day-gifts" aria-label="Gift finder">
    <div class="day-heading"><h2>Find a gift</h2><button class="day-icon" aria-label="Close" data-day-close>×</button></div>
    <form action="{{ route('marketplace.public.shop') }}" method="get">
        <label>Collection<select name="category"><option value="">All collections</option>
            @foreach($photos as $collection)<option value="{{ $collection['name'] }}">{{ $collection['name'] }}</option>@endforeach
        </select></label>
        <label>Budget<select name="budget"><option value="25">Up to $25</option><option value="50">Up to $50</option><option value="100">Up to $100</option></select></label>
        <button class="day-primary">Find gifts</button>
    </form>
</dialog>
<audio data-day-song preload="none" src="{{ $art }}market-entrance.mp3"></audio>
<dialog class="day-modal" id="day-welcome" aria-labelledby="day-greeting"
    @if(!\App\Services\Marketplace\MemberHome::current()?->needsChoice) data-day-autostart @endif>
    <div class="day-welcome-content">
        <button class="day-icon" aria-label="Skip welcome" data-day-close>×</button>
        <img class="day-welcome-art" src="{{ $art }}market.webp" alt="">
        <img class="day-mark" src="{{ $marketBrand::art('ink.svg') }}" data-motion="{{ $marketBrand::art('ink-motion.svg') }}" alt="{{ $marketBrand::name() }}">
        <h2 id="day-greeting">Welcome to<br><em>your local market.</em></h2>
        @if($towns->isNotEmpty())
            <div class="day-towns">Made in <b data-day-towns="{{ $towns->toJson() }}">{{ $towns->first() }}</b></div>
        @endif
        <div class="day-enter">
            <button class="day-primary" data-day-enter>Enter the market</button>
            <button class="day-icon" data-day-sound aria-label="Play guitar on entry" aria-pressed="true">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M3 9h4l5-4v14l-5-4H3z"/><path class="day-waves" d="M16 8a6 6 0 0 1 0 8m3-11a10 10 0 0 1 0 14"/><path class="day-silent" d="m16 9 6 6m0-6-6 6"/>
                </svg>
            </button>
        </div>
    </div>
</dialog>
