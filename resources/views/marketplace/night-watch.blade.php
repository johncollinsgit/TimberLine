<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#0b121b">
    <title>Night Watch · Markets &amp; Makers HQ</title>
    <link rel="icon" href="/images/marketplace/tent/mark.svg">
    <link rel="stylesheet" href="/images/marketplace/night/watch.css?v={{ substr(hash_file('sha256', public_path('images/marketplace/night/watch.css')), 0, 16) }}">
    <link rel="stylesheet" href="/images/marketplace/night/growth.css?v={{ substr(hash_file('sha256', public_path('images/marketplace/night/growth.css')), 0, 16) }}">
    <script defer src="/images/marketplace/night/network.js?v={{ substr(hash_file('sha256', public_path('images/marketplace/night/network.js')), 0, 16) }}"></script>
    <script defer src="/images/marketplace/night/growth.js?v={{ substr(hash_file('sha256', public_path('images/marketplace/night/growth.js')), 0, 16) }}"></script>
    <script defer src="/images/marketplace/night/watch.js?v={{ substr(hash_file('sha256', public_path('images/marketplace/night/watch.js')), 0, 16) }}"></script>
</head>
<body>
<main id="mm-ops-atlas" data-base="{{ route('marketplace.operator.hq.watch') }}">
    <div class="sky">
        <header class="chrome">
            <div class="brand row">
                <img src="/images/marketplace/tent/mark.svg" width="33" height="33" alt="Markets and Makers">
                <h1>Night Watch</h1>
            </div>
            <nav class="switch" aria-label="Dashboard">
                <button data-tab="overview" aria-pressed="true">Overview</button>
                <button data-tab="growth" aria-pressed="false">Growth</button>
                <button data-tab="map">Map</button>
                <button data-tab="missions">Missions <span class="count"></span></button>
                <a class="back" href="{{ route('marketplace.operator.hq') }}">Sales HQ</a>
            </nav>
            <div class="actions row">
                <button id="online" aria-label="Active sessions in the last five minutes"></button>
                <button id="review" aria-label="Needs review" aria-controls="attention">
                    <svg width="20" height="20" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9a6 6 0 0 1 12 0c0 6 2.5 5.4 2.5 8H3.5C3.5 14.4 6 15 6 9M10 20a2.5 2.5 0 0 0 4 0"/></svg>
                </button>
                <div role="group" aria-label="Reporting period" class="switch period">
                    <button data-days="1">Today</button>
                    @foreach ([7, 30, 90] as $days)
                        <button data-days="{{ $days }}" aria-label="{{ $days }} days">{{ $days }}D</button>
                    @endforeach
                </div>
            </div>
        </header>
        <section class="hero" aria-label="Highlights">
            <div class="hero-reading">
                <button id="contribution" data-costs aria-haspopup="dialog">
                    <span id="basis-label">Kept after direct costs</span>
                    <strong id="kept"></strong>
                    <span class="change"></span>
                </button>
                <button id="mobile-online" aria-label="Active sessions in the last five minutes"></button>
            </div>
            <div class="facts">
                <button data-fact="orders">Orders<strong></strong></button>
                <button data-fact="active_makers">Active makers<strong></strong></button>
                <button data-fact="active_markets">Active markets<strong></strong></button>
            </div>
        </section>
    </div>
    <div id="notice" role="status" hidden></div>
    <section data-page="overview" class="deck">
        <div class="nw-summaries" id="nw-overview" role="group" aria-label="Explore site traffic"></div>
        <div class="overview">
            <section id="trends" aria-label="Trends">
                <div class="chart-head">
                    <div class="views" role="group" aria-label="Trend chart">
                        <button data-chart="money">Money</button>
                        <button data-chart="fulfillment" aria-label="Pickup vs shipping"><span class="long">Pickup vs shipping</span><span class="short">Fulfillment</span></button>
                        <button data-chart="signups">Signups</button>
                        <button data-chart="activity">Activity</button>
                    </div>
                    <span id="chart-window"></span>
                    <select id="basis" aria-label="Show financial amounts">
                        <option value="daily">Daily</option><option value="total">Running total</option>
                    </select>
                    <select id="measure" aria-label="Chart metric"></select>
                    <select id="role" aria-label="Role at signup" hidden>
                        <option value="all">All roles</option>
                        <option value="shopper">Shoppers</option>
                        <option value="maker">Makers</option>
                        <option value="organizer">Organizers</option>
                    </select>
                </div>
                <section id="sources" hidden>
                    <div class="row apart">
                        <h3 id="signup-count"></h3>
                        <div class="switch" role="group" aria-label="Signup sources">
                            <button data-source="answers" aria-pressed="true">What people said</button>
                            <button data-source="links" aria-pressed="false">Tracked links</button>
                        </div>
                    </div>
                    <div id="channels" aria-live="polite"></div>
                    <small id="coverage"></small>
                </section>
                <div id="money-series" hidden>
                    <div class="series-keys" id="gross-label"></div>
                    <div id="gross-plot"></div>
                    <div class="series-keys" id="business-labels"></div>
                </div>
                <div class="row apart graph-caption"></div>
                <div id="graph"></div>
                <small class="warning" role="status" id="money-warning" hidden></small>
            </section>
            <aside class="rail">
                <section class="ai">
                    <div class="row"><span class="orb" aria-hidden="true"></span><h2>Dot</h2></div>
                    <p class="insight"></p>
                    <div class="row">
                        <button id="insight-link" class="pill">See breakdown</button>
                        <button class="ask" aria-haspopup="dialog" aria-controls="dot">Ask Dot</button>
                    </div>
                </section>
                <section id="attention" aria-labelledby="review-title" tabindex="-1">
                    <div class="row apart"><h3 id="review-title">Needs review</h3><button id="all-tasks" aria-expanded="false">Show all</button></div>
                    <div id="urgent"></div>
                    @foreach (['pending_makers'=>['Maker applications',route('marketplace.operator.index',['tab'=>'makers'])],
                        'organizers'=>['Organizer requests',route('marketplace.operator.index',['tab'=>'markets']).'#organizer-access'],
                        'reported'=>['Member reports',route('marketplace.operator.community',['filter'=>'reported'])],
                        'flagged'=>['Flagged posts',route('marketplace.operator.community',['filter'=>'pending'])],
                        'orders'=>['Orders to review',route('marketplace.operator.index',['tab'=>'orders'])],
                        'failures'=>['Delivery issues','#delivery']] as $key => [$label,$url])
                        <a class="line" href="{{ $url }}">{{ $label }} <strong data-queue="{{ $key }}"></strong></a>
                    @endforeach
                    <a class="line" href="{{ route('marketplace.operator.community') }}">Moderation queue</a>
                </section>
            </aside>
        </div>
        <div class="row apart subhead">
            <h2>Activity</h2>
            <div class="row"><button id="refresh"><span class="stamp"></span> Refresh</button>
                <details id="options"><summary>Customize</summary><div class="row"></div></details>
            </div>
        </div>
        <section id="commerce" aria-label="Purchases" tabindex="-1">
            <div class="commerce-head row apart">
                <h3>Purchases</h3>
                <div class="switch" role="group" aria-label="Fulfillment">
                    <button data-method="">All</button><button data-method="pickup_">Pickup</button><button data-method="shipping_">Shipping</button>
                </div>
            </div>
            <div class="purchase-facts"></div>
            <small id="mixed-note"></small>
            <div id="sellers" hidden></div>
        </section>
        <div class="panels">
            <article id="money"><h3>Money</h3><div></div><small>Earned revenue before operating expenses. Sales and maker allocations are separate.</small></article>
            <article id="social"><h3>Community</h3><div></div><h3>Public discussions</h3><div id="topics"></div></article>
            <article id="markets"><h3>Markets &amp; shops</h3><div></div><button data-goto="map">Open regional map</button></article>
            <article id="makers"><h3>Latest makers</h3><div></div></article>
            <article id="shopping"><h3>Shopping · all orders</h3><div></div></article>
            <article id="delivery"><h3>Notifications</h3><div></div><h3>Last 24 hours</h3><div id="issues"></div></article>
        </div>
    </section>
    <dialog id="costs" aria-labelledby="cost-title">
        <div class="row apart"><h2 id="cost-title">What we kept</h2><button data-close>Close</button></div>
        <div id="money-foot">
            <div id="cost-lines"></div>
            <div class="row apart estimate">
                <small id="basis-note"></small>
                <button id="estimates" aria-pressed="false" hidden>Include estimate</button>
                <a href="{{ route('marketplace.operator.pilot') }}">Cost settings</a>
            </div>
            <details>
                <summary>What’s included</summary>
                <div class="money-detail">
                    <div><strong>Gross sales</strong><small>Marketplace merchandise before discounts and refunds. Excludes tax, shipping and external checkout.</small></div>
                    <div><strong>Our take</strong><small>Earned commission after organizer shares, Maker Plus and collected Shopify fees.</small></div>
                    <div><strong>Our costs</strong><small>Processing paid by Markets &amp; Makers after recoveries, plus shipping we covered.</small></div>
                </div>
            </details>
        </div>
    </dialog>
    <dialog id="dot" aria-labelledby="dot-title" class="answer">
        <div class="row apart"><h2 id="dot-title">Ask Dot</h2><button data-close>Close</button></div>
        <small id="mode">Strategy</small>
        <form id="question" class="row"><input type="text" required name="question" maxlength="300" aria-label="Ask Dot" placeholder="What needs attention?"><button type="submit">Analyze</button></form>
        <div class="row"><button data-ask="What changed in revenue?">Revenue</button><button data-ask="Where are shoppers saving markets?">Local interest</button><button data-ask="Community growth">Community</button><button data-ask="Compare pickup and shipping">Pickup vs shipping</button><button id="draft-link">Draft an invitation</button></div>
        <p id="answer"></p>
        <div id="explain" aria-live="polite"></div>
    </dialog>
    @include('marketplace.partials.night-watch-growth')
    <section data-page="map" hidden>
        <div class="field">
            <div class="terrain">
                <div class="layers row apart">
                    <div class="switch" role="group" aria-label="Map layer">
                        <button data-layer="commission_cents">Revenue</button><button data-layer="saves">Market saves</button><button data-layer="makers">Makers</button>
                    </div>
                    <select aria-label="Town" id="town"></select>
                </div>
                <div class="world" role="group" aria-label="Pick a market area">
                    <canvas aria-hidden="true"></canvas><div class="grid"></div><div class="borders" aria-hidden="true"></div>
                    <span class="state" style="left:12%;top:20%">TN</span><span class="state" style="left:39%;top:46%">NC</span>
                    <span class="state" style="left:10%;top:91%">GA</span><span class="state" style="left:85%;top:82%">SC</span>
                    <div class="pins"></div>
                </div>
                <div class="playhead row"><button class="play">Replay</button><input type="range" aria-label="Cumulative through day" min="1" step="1"><span class="readtime"></span></div>
            </div>
            <aside class="aside" aria-label="Selected area"></aside>
        </div>
        <div class="deck">
            <h2>Market areas</h2>
            <p id="reconcile"></p>
            <small>Pickup commission is grouped by market town. Amounts below three buyers per town per day stay outside the map. Pickup makers and dates look ahead 30 days.</small>
            <div id="areas"></div>
        </div>
        <details class="source"><summary>Map sources</summary>@include('marketplace.partials.night-watch-credits')</details>
    </section>
    <section class="deck" data-page="missions" hidden>
        <h2>Local missions</h2>
        <div id="missions" class="panels"></div>
        <div class="panels">
            <article>
                <h3>Pickup goal</h3>
                <form id="goal" class="stack">
                    <label>Market area<select name="town" required></select></label>
                    <label>Target shops within 30 days<input type="number" required min="1" max="999" value="5" name="goal"></label>
                    <button class="cta">Track mission</button>
                </form>
            </article>
            <article class="wide">
                <h3>Maker invitation</h3>
                <form id="invitation" class="stack">
                    <div class="row"><label>Area<select name="town" required></select></label>
                    <label>Maker<select name="maker" required></select></label></div>
                    <label>Message<textarea name="body" maxlength="800" rows="3" placeholder="Start with a draft from Dot or write your own."></textarea></label>
                    <div class="review" aria-live="polite"></div>
                    <div class="row"><button type="submit">Review draft</button><button type="reset">Dismiss</button></div>
                    <small>Approval saves a private draft. Nothing is sent automatically.</small>
                </form>
            </article>
        </div>
        <div id="drafts"></div>
    </section>
    <noscript>Night Watch requires JavaScript. <a href="{{ route('marketplace.operator.hq') }}">Open sales overview</a></noscript>
</main>
<script type="application/json" id="watch-data">{!! Illuminate\Support\Js::encode($data) !!}</script>
</body>
</html>
