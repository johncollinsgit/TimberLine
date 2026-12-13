<aside class="market-intro" data-market-intro aria-label="About Markets and Makers">
    <button class="market-intro-dismiss" type="button" aria-label="Hide introduction" hidden>×</button>
    <h2>Made near you</h2>
    <p>See how a piece was made, ask the maker a question or find their next market.</p>
    <div class="inline-actions">
        <a class="button compact" href="{{ route('marketplace.public.join') }}">Join the community</a>
        <a class="text-link" href="{{ route('marketplace.public.markets') }}">Find a market</a>
    </div>
</aside>
@vite('resources/js/marketplace-welcome.js')
