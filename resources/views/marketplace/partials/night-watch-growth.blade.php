<section data-page="growth" id="nw-growth" hidden aria-label="Growth">
    <header class="nw-title">
        <div>
            <h2>Growth</h2>
            <small id="nw-when"></small>
        </div>
        <nav class="switch" aria-label="Growth views">
            <button data-panel="network">Network</button>
            <button data-panel="traffic">Traffic</button>
            <button data-panel="makers">Maker journey</button>
        </nav>
        <button id="nw-refresh" aria-label="Refresh growth data">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 11a8 8 0 1 0-2 6M20 4v7h-7"/></svg>
            Refresh
        </button>
    </header>
    <div data-growth="network" class="nw-network">
        <section class="nw-field">
            <div class="nw-bar">
                <div role="group" class="nw-key" aria-label="Network filter">
                    <button data-kind="all">All</button>
                    <button data-kind="maker"><i></i><span>Makers</span></button>
                    <button data-kind="market"><i></i><span>Markets</span></button>
                </div>
                <div class="nw-controls">
                    <button id="nw-minus" aria-label="Zoom out">−</button>
                    <button id="nw-fit" aria-label="Reset zoom">100%</button>
                    <button id="nw-plus" aria-label="Zoom in">+</button>
                </div>
            </div>
            <div class="nw-viewport">
                <div class="nw-orbit" role="group" aria-label="Maker and market connections"></div>
            </div>
            <div class="nw-replay">
                <button id="nw-play">Replay</button>
                <input id="nw-day" type="range" aria-label="Network history" min="1" value="1">
                <button id="nw-now">Latest</button>
            </div>
            <div class="nw-caption"><span id="nw-counts"></span><span id="nw-status" role="status"></span></div>
        </section>
        <aside class="nw-card nw-side">
            <input id="nw-search" type="search" placeholder="Find a maker or market" aria-label="Find a maker or market" maxlength="96">
            <button id="nw-pending" type="button" aria-pressed="false" hidden></button>
            <div id="nw-selection"></div>
            <div class="nw-index"><span>Directory</span><span>Activity</span></div>
            <div id="nw-directory" aria-label="Network directory"></div>
        </aside>
    </div>
    <div data-growth="traffic" hidden>
        <div class="nw-summaries" id="nw-traffic" role="group" aria-label="Select a traffic metric"></div>
        <div class="nw-columns">
            <section class="nw-card" id="nw-trend"></section>
            <section class="nw-card" id="nw-ranking"></section>
        </div>
    </div>
    <div data-growth="makers" hidden>
        @if(!empty($launchQueue))
            <section class="nw-card nw-setup">
                <h3>Import issues &amp; shops stalled for 24h</h3>
                @foreach($launchQueue as $row)
                    <a href="{{ route('marketplace.operator.maker.detail', $row['id']) }}">
                        <strong>{{ $row['name'] }}</strong><span>{{ $row['step'] }}</span><small>{{ $row['who'] }} · {{ $row['since'] }}</small>
                    </a>
                @endforeach
            </section>
            <style>
                .nw-setup{max-height:290px;overflow:auto;margin-bottom:1rem}
                .nw-setup a{display:flex;flex-wrap:wrap;align-items:center;gap:4px 16px;min-height:48px;padding:8px 0;border-top:1px solid #92b9c44d;color:inherit;text-decoration:none}
                .nw-setup strong{flex:1 0 170px;overflow-wrap:anywhere}.nw-setup span{flex:2 0 180px}.nw-setup a:hover strong{text-decoration:underline}
            </style>
        @endif
        <div class="nw-summaries" id="nw-milestones" role="group" aria-label="Select a maker milestone"></div>
        <div class="nw-columns">
            <section class="nw-card" id="nw-detail"></section>
            <section class="nw-card" id="nw-funnel"></section>
        </div>
    </div>
</section>
