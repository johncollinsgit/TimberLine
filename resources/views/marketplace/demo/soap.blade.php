@extends('marketplace.demo.frame')
@section('title', 'Rill & Fern Soap Co. · Maker demo')
@section('visitor-label', 'Shop as a customer')
@section('workspace-label', 'Maker workspace')
@section('art')
    @include('marketplace.demo.soap-art')
@endsection
@section('visitor')
<header class="mm-profile-header">
    <div class="try-hero">
        <div class="mm-profile-cover"><img src="/images/marketplace/welcome/blue-ridge.webp" width="1280" height="360" alt="Watercolor of the Blue Ridge at sunrise"></div>
        @include('marketplace.demo.logo', ['kind' => 'soap'])
        <div class="mm-profile-name">
            <h1>Rill &amp; Fern Soap Co.</h1>
            <p class="mm-profile-location">Blue Ridge, Georgia</p>
        </div>
    </div>
    <div class="try-details">
        <p>I’m June. I pour small batches of soap in my studio above the creek, then cut, cure and wrap each bar by hand.</p>
        <div class="try-actions">
            <button type="button" class="try-alt" data-follow aria-pressed="false">Follow maker</button>
            <button type="button" class="try-btn" data-bag>@include('marketplace.partials.icon', ['name' => 'bag']) <span>Bag (<span data-count>0</span>)</span></button>
        </div>
    </div>
    <nav class="mm-profile-nav" aria-label="Shop sections">
        <a href="#soap-shop">Products</a><a href="#soap-dates">Markets</a><a href="#soap-news">Updates</a>
    </nav>
</header>
<section class="mm-profile-panel" id="soap-shop">
    <div class="try-row"><h2>On the curing rack</h2>
        <button type="button" class="try-alt" aria-pressed="false" data-saved>Saved (0)</button>
    </div>
    <div class="try-shelf">
        @foreach($bars as $key => $bar)
            <article data-card="{{ $key }}">
                <button type="button" class="try-product" data-bar="{{ $key }}" aria-haspopup="dialog">
                    @include('marketplace.demo.bar-art')
                    <strong>{{ $bar['name'] }}</strong><small>{{ $bar['notes'] }}</small><span>${{ $bar['price'] }} · 4 oz</span>
                </button>
                <button type="button" class="try-heart" data-heart="{{ $key }}" aria-label="Save {{ $bar['name'] }}" aria-pressed="false">
                    <svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M12 21 3.8 12.7C-2 6.5 6 .2 12 6.1 18 .2 26 6.5 20.2 12.7Z"/></svg>
                </button>
            </article>
        @endforeach
    </div>
    <p hidden data-none>Tap the heart on a bar to save it here.</p>
</section>
<div class="try-cols">
    <section class="mm-profile-panel" id="soap-dates">
        <h2>Meet me at the market</h2>
        @foreach($markets as $index => $market)
            <div class="try-line try-divider">
                <span class="try-date">{{ $market['date']->format('M') }}<b>{{ $market['date']->format('j') }}</b></span>
                <div class="try-spread"><strong>{{ $market['name'] }}</strong><small>{{ $market['date']->format('D') }} · {{ $market['hours'] }} ET · Booth {{ $market['booth'] }}</small></div>
                <button class="try-link" data-pick="{{ $index }}">Try pickup</button>
            </div>
        @endforeach
        <a class="try-link" href="{{ route('marketplace.public.demo.market') }}">See the Fern Hollow booth map →</a>
    </section>
    <section class="mm-profile-panel" id="soap-news">
        <h2>Notes from June</h2>
        <div class="try-divider" data-local-post hidden><small>Just now · Demo post</small><p></p></div>
        @foreach(['rose' => 'The new rose loaf is ready. I cut the first slice this morning and found a perfect pink curl in the middle.', 'fir' => 'By popular request, the cedar bars are back. I’ll bring a fresh box to Fern Hollow.'] as $key => $text)
            <div class="try-line try-divider try-story">
                @include('marketplace.demo.bar-art')
                <div class="try-spread"><small>{{ $loop->first ? 'Today' : 'Last Saturday' }}</small><p>{{ $text }}</p>
                    <button class="try-link" data-bar="{{ $key }}">See {{ $bars[$key]['name'] }}</button>
                </div>
            </div>
        @endforeach
    </section>
</div>
@endsection
@section('workspace')
<header class="try-desk">
    <h1>June’s workspace</h1>
    <p>Rill &amp; Fern Soap Co. · Practice packing an order or add a new pickup from the customer view.</p>
    <div class="try-stats">
        <div><strong data-pack></strong>To pack</div><div><strong data-ready></strong>Ready for pickup</div><div><strong data-collected></strong>Collected</div>
    </div>
</header>
<section class="mm-profile-panel">
    <h2>Market pickups</h2>
    <div data-orders></div>
    <small>Demo handoffs only. No notifications or payments.</small>
</section>
<div class="try-cols">
    <section class="mm-profile-panel">
        <h2>Available bars</h2><small>Changes appear in the sample shop.</small>
        @foreach($bars as $key => $bar)
            <label class="try-line try-divider" style="display:flex">
                <span class="try-spread">{{ $bar['name'] }}</span>
                <input type="number" class="try-stock" data-stock="{{ $key }}" min="0" max="99" step="1" value="{{ 8 + 3 * $loop->index }}">
            </label>
        @endforeach
    </section>
    <section class="mm-profile-panel">
        <div class="try-stack">
            <h2>Post a shop update</h2>
            <label>Note for customers<textarea rows="4" maxlength="240" data-post>I'm packing Morning Oat for Saturday. Find me at booth B12 under the sycamore!</textarea></label>
            <button class="try-btn" data-publish>Show on demo profile</button>
            <small>Use sample text only. The note disappears when you reload.</small>
        </div>
    </section>
</div>
@endsection
@section('dialogs')
<dialog class="try-modal" data-product aria-labelledby="soap-title">
    <button class="try-close" data-dismiss aria-label="Close product">×</button>
    <div class="try-stack">
        <div data-picture></div>
        <div><h2 id="soap-title"></h2><strong data-price></strong></div>
        <p data-story></p><small data-finish></small>
        <details><summary>Ingredients</summary>Olive oil, coconut oil, shea butter, water and sodium hydroxide. <span data-ingredients></span>.</details>
        <div class="try-line"><label>Quantity<input class="try-stock" data-amount type="number" min="1" value="1"></label>
            <button class="try-btn try-spread" data-add>Add to demo bag</button></div>
        <small role="status" data-left></small>
    </div>
</dialog>
<dialog class="try-modal" data-cart aria-labelledby="soap-bag">
    <button class="try-close" data-dismiss aria-label="Close demo bag">×</button>
    <h2 id="soap-bag">Demo bag</h2>
    <div class="try-stack" data-checkout>
        <div data-lines></div>
        <strong data-total></strong>
        <label>Choose a pickup market
            <select data-market>
                @foreach($markets as $index => $market)
                    <option value="{{ $index }}">{{ $market['name'] }} · {{ $market['date']->format('M j') }}</option>
                @endforeach
            </select>
        </label>
        <p class="try-note" data-spot></p>
        <label class="try-confirm"><input type="checkbox" data-agree> I understand I’d need to collect my order at this booth during market hours.</label>
        <button class="try-btn" data-reserve disabled>Simulate market pickup</button>
        <button class="try-alt" data-continue>Continue shopping</button>
        <small>No charge, reservation or message will be made.</small>
    </div>
    <div class="try-stack" data-finished hidden>
        <strong data-receipt></strong><p>This is a sample pickup. Nothing was ordered or charged.</p>
        <button class="try-btn" data-handoff>Pack this order as June</button>
    </div>
</dialog>
@endsection
@section('tools')
    @include('marketplace.demo.soap-tools')
@endsection
@section('counterpart')
    <a class="try-link" href="{{ route('marketplace.public.demo.market') }}">Try running Fern Hollow Market →</a>
@endsection
