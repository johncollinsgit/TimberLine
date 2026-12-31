<div class="mm-opening-scene">
    <img src="/images/marketplace/pottery-workbench.webp" alt="" width="660" height="240">
    @if($inDialog)
        <button class="mm-opening-close" type="button" aria-label="Close early access" data-opening-dismiss autofocus>
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M6 18 18 6"/></svg>
        </button>
    @endif
</div>
<div class="mm-opening-content">
    <div class="mm-opening-date">{{ \App\Services\Marketplace\OpeningAnnouncement::SHOPPER_OPENING }}</div>
    <h2 id="mm-opening-title">Find us between Saturdays.</h2>
    <p>Meet local makers and save your favorite finds now.</p>
    <form action="{{ route('marketplace.public.opening.signup') }}" method="post" data-opening-form>
        @csrf
        <label for="mm-opening-email">Email me when the market opens</label>
        <div class="mm-opening-fields">
            <input id="mm-opening-email" name="email" type="email" autocomplete="email" placeholder="Email address" maxlength="254" required>
            <button type="submit">Notify me</button>
        </div>
    </form>
    <p role="status" data-opening-message></p>
    <div class="mm-opening-paths">
        <a href="{{ route('marketplace.public.join.path', 'maker') }}">Open your shop</a>
        <a href="{{ route('marketplace.public.join.path', 'organizer') }}">List your market</a>
    </div>
    @if($inDialog)
        <button type="button" class="mm-opening-browse" data-opening-dismiss>Continue exploring</button>
    @else
        <a class="mm-opening-browse" href="{{ route('marketplace.public.home') }}">Continue exploring</a>
    @endif
</div>
