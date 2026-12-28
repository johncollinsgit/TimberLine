<section data-mm-pane class="me-finder" id="markets" aria-labelledby="me-title" data-event-finder>
    @if($plusOwner ?? false)
        @vite(['resources/css/marketplace-maker-notes.css', 'resources/js/marketplace-maker-notes.js'])
    @endif
    @if(isset($pickupProduct))
        <div class="me-pickup-return">
            <p>Pickup for <strong>{{ $pickupProduct->title }}{{ filled($pickupProduct->variant_label) ? ' · '.$pickupProduct->variant_label : '' }}</strong></p>
            <a class="button secondary" href="{{ route('marketplace.public.maker.delivery', ['id' => $maker->id, 'step' => 'items', 'listing' => $pickupProduct->id], false) }}">Back to delivery</a>
        </div>
    @endif
    <div class="me-banner">
    <header class="me-heading">
        <h1 id="me-title">Find an event</h1>
        @if($canPlanMarkets)
            <a class="me-plan" href="{{ route('marketplace.public.maker.market-plan', $maker->id) }}">
                <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><rect x="3" y="5" width="18" height="16" rx="3"/><path d="M7 3v4m10-4v4M3 10h18m-9 3v5m-2.5-2.5h5"/></svg>
                Plan dates
            </a>
        @endif
        @if($maker->status === 'approved' || ($canPlanMarkets && (!($plusOwner ?? false) || ($canContribute ?? false))))
            <details class="me-tools">
                <summary aria-label="Market tools">@include('marketplace.partials.maker-glyph', ['glyph'=>'more'])</summary>
                <nav aria-label="Market tools">
                    @if($canPlanMarkets)
                        @unless($plusOwner ?? false)
                            <a href="{{ route('marketplace.public.applications.details', $maker->id) }}">Saved answers</a>
                        @endunless
                        @if($canContribute ?? false)
                            <a href="{{ route('marketplace.public.plus.notes.mine', $maker->id) }}">Share a market note</a>
                        @endif
                    @endif
                    @if($maker->status === 'approved')
                    <a href="?tab=booth-fees">Maker desk &amp; booth fees</a>
                    <a href="?tab=pickups">Pickups</a>
                    <a href="{{ route('marketplace.public.maker.closeout', $maker->id) }}">Cash box &amp; SNAP closeout</a>
                    @endif
                </nav>
            </details>
        @endif
    </header>
    @if($events->isNotEmpty())
        <div data-event-controls class="me-controls" hidden>
            <label class="me-search">
                @include('marketplace.partials.icon', ['name'=>'search'])
                <input type="search" data-event-search placeholder="Market or city" aria-label="Search by market, city or month" autocomplete="off">
            </label>
            <button type="button" data-event-mine aria-pressed="false">My events</button>
            <span role="status" class="sr-only" data-event-count></span>
        </div>
    @endif
    </div>
    @if($events->isNotEmpty())
        <div class="me-empty" data-event-empty hidden>
            <h2>No matching dates</h2>
            <button type="button" class="button" data-event-clear>Show all events</button>
        </div>
    @endif
    @if($plusOwner ?? false)
        <div class="mn-strip">
        <a class="me-plus-entry" href="{{ route('marketplace.public.plus.workspace', $maker->id) }}">
            @include('marketplace.partials.maker-glyph',['glyph'=>'star'])
            <span><strong>Maker Plus</strong> · {{ $plusActive ? 'Planner & tracker' : 'Fees & deadlines' }}</span>
            <svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 5 7 7-7 7"/></svg>
        </a>
        <div class="mn-shortcuts">
            @if(config('marketplace.applications') && ($plusActive || \App\Models\Marketplace\MarketDraft::forOwner($maker->id, (int) request()->session()->get('marketplace_identity'))->exists()))
                <a class="mn-link" href="{{ route('marketplace.public.assistant.index', $maker->id) }}">My applications</a>
            @endif
            @include('marketplace.plus.notes-link', ['unlocked'=>$plusActive, 'noteEvent'=>null])
            @if($canPlanMarkets)
                <a class="mn-link" href="{{ route('marketplace.public.applications.details', $maker->id) }}">Saved answers</a>
            @elseif($canContribute ?? false)
                <a class="mn-link" href="{{ route('marketplace.public.plus.notes.mine', $maker->id) }}">Add a note</a>
            @endif
        </div>
        </div>
        <style>.me-finder .me-plus-entry{display:flex;align-items:center;gap:.62rem;margin:.65rem 0;padding:.7rem .85rem;min-height:46px;color:#264d37;background:#eef2e7;border-radius:.85rem;font-size:.92rem;text-decoration:none}.me-plus-entry span{flex:1}.me-plus-entry svg{flex:none}.me-plus-entry:hover{background:#e5ebdb}</style>
    @endif
    <div class="me-grid">
        @forelse($events as $event)
            @include('marketplace.partials.maker-event-card', $event)
        @empty
            <div class="me-empty">
                <img src="/images/marketplace/welcome/market.webp" alt="" width="320" height="140">
                <h2>No upcoming events</h2>
                <p>New market dates will appear here.</p>
            </div>
        @endforelse
    </div>
    @if($credits->isNotEmpty())
        <details class="me-credits">
            <summary>Photo credits</summary>
            @foreach($credits as $item)
                @php($cover = $item['cover'])
                <p><strong>{{ $item['market']->name }}</strong><br>
                @if($cover['scope'] === 'craft')
                    Illustrative photo · <a href="{{ $cover['source'] }}" rel="external noreferrer">{{ $cover['credit'] }}</a>
                @else
                    @include('marketplace.partials.event-credit')
                @endif</p>
            @endforeach
        </details>
    @endif
</section>
@if($events->isNotEmpty())
    <dialog class="me-application" id="maker-application-dialog" data-application-dialog data-maker-id="{{ $maker->id }}" aria-labelledby="me-application-title">
        <div class="me-application-bar">
            <h2 id="me-application-title">Maker application</h2>
            <a data-application-full aria-label="Open full page" title="Open full page">
                <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9V3h6m6 0h6v6m0 6v6h-6m-6 0H3v-6"/></svg>
                <span>Open full page</span>
            </a>
            <button type="button" data-application-close aria-label="Close application" autofocus>
                <svg aria-hidden="true" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round"><path d="m5 5 14 14M19 5 5 19"/></svg>
            </button>
        </div>
        <div class="me-application-body" data-application-body>
            <div role="status" data-application-status>
                <p>Opening application…</p>
                <a class="button" data-application-fallback hidden>Open full page</a>
            </div>
        </div>
    </dialog>
@endif
