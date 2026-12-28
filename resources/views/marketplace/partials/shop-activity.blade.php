<section class="md-analytics" data-shop-activity
    data-endpoint="{{ route('marketplace.public.maker.activity', $maker->id) }}"
    data-today="{{ now(config('marketplace.timezone'))->toDateString() }}"
    data-base="{{ route('marketplace.public.maker.dashboard', $maker->id) }}"
    data-urgent="{{ $urgent ? '1' : '0' }}" aria-label="Shop activity" hidden>
    <div class="md-line md-options">
        <h2>Shop activity</h2>
        <div class="md-controls">
            <button type="button" data-dates aria-haspopup="dialog">
                <svg aria-hidden="true" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="5" width="18" height="16" rx="3"/><path d="M7 2v6m10-6v6M3 10h18M7 14h3m2 0h3M7 17h3"/></svg>
                <span>Date range</span>
            </button>
            <button type="button" data-compare aria-haspopup="dialog">Compare</button>
        </div>
    </div>
    <p data-load role="status">Loading shop activity…</p>
    <div data-results hidden>
        <div class="md-cards" role="group" aria-label="Metric">
            @foreach(['views'=>['Shop views','eye'],'sales'=>['Net sales','fees'],'pickups'=>['Pickups','markets'],'shipments'=>['Shipped','orders']] as $key=>[$title,$icon])
                <button type="button" data-metric="{{ $key }}" aria-pressed="false">
                    <span>@include('marketplace.partials.maker-glyph',['glyph'=>$icon]) {{ $title }}</span>
                    <strong></strong><small></small><svg class="md-spark" viewBox="0 0 96 28" aria-hidden="true"></svg>
                </button>
            @endforeach
        </div>
        <div class="md-panel">
            <div class="md-line">
                <div><strong data-title></strong><small data-subtitle></small></div>
                <div class="md-controls md-switch">
                    <button type="button" data-step="1">Daily</button>
                    <button type="button" data-step="7">Weekly</button>
                </div>
            </div>
            <div class="md-chart">
                <svg data-plot role="slider" tabindex="0" aria-label="Select a day or week. Press Enter for details." aria-valuemin="1"></svg>
                <div class="md-tip" hidden></div>
                <div class="md-empty" hidden></div>
            </div>
            <div class="md-line md-foot">
                <div data-legend></div><button type="button" data-report>View report</button>
            </div>
            <button type="button" data-unknown hidden></button>
        </div>
    </div>
    <div data-operations hidden>
        <div class="md-panels">
            <section class="md-panel md-next">
                <div class="md-line"><strong>Needs attention</strong><a href="{{ $ordersUrl }}">All orders</a></div>
                <div data-priorities></div>
            </section>
            <section class="md-panel">
                <div class="md-line"><strong>Best sellers</strong><a href="?tab=products">Products</a></div>
                <div data-products></div>
            </section>
        </div>
        <div class="md-line md-extra"><a href="{{ $statsUrl }}">Sales &amp; video report</a>
            @if(config('marketplace.applications'))<a href="{{ route('marketplace.public.assistant.index',$maker->id) }}">My applications</a>@endif
            <a href="{{ $inboxUrl }}">{{ number_format($home['stats']['engagement']) }} messages this week</a>
        </div>
    </div>
    <dialog data-popup aria-labelledby="md-label">
        <div class="md-line"><h2 id="md-label"></h2><button type="button" data-close>Close</button></div>
        <div data-body></div>
    </dialog>
</section>
