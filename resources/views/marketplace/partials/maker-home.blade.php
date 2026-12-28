@php
    $market = $home['packingMarket'] ?? $home['market'];
    $approved = $maker->status === 'approved';
    $draft = $maker->status === 'pending';
    $profile = app(\App\Services\Marketplace\MakerProfile::class);
    $conversation = $home['conversation'];
    $neighbor = $home['neighbor'];
    $ordersUrl = route('marketplace.public.maker.dashboard', ['id'=>$maker->id, 'tab'=>'orders']);
    $firstProductUrl = route('marketplace.public.maker.dashboard', ['id'=>$maker->id, 'tab'=>'products', 'new'=>1]).'#new-product';
    $editUrl = route('marketplace.public.maker.profile.edit', $maker->id);
    if ($market && !($basketPreview ?? false)) {
        $covers = app(\App\Services\Marketplace\MarketCovers::class);
        $covers->attach($market->newCollection([$market]));
        $photo = $covers->display($market, 'hero');
        // The two imported TR flyers have their own title and date printed on them.
        if (in_array(basename($photo['src']), ['trfm-merry-market.jpg', 'trfm-vendor.jpg'], true)) {
            $photo = ['src'=>'/images/marketplace/welcome/market.webp'];
        }
        $start = $market->starts_at->timezone($market->timezone);
        $end = $market->ends_at->timezone($market->timezone);
        $clock = fn ($date) => $date->format($date->minute ? 'g:i A' : 'g A');
    } elseif (!($basketPreview ?? false)) {
        $photo = ['src'=>($approved ? $profile->coverImage($maker) : null) ?: '/images/marketplace/welcome/maker.webp'];
    }
@endphp
@if($basketPreview ?? false)
    @include('marketplace.partials.basket-maker-home')
@else
<section class="mh-hero" aria-labelledby="mh-title">
    <img class="mh-photo" src="{{ $photo['src'] }}" alt="" fetchpriority="high" width="1280" height="600">
    <div class="mh-caption">
        @if($market)
            <span class="mh-day">
                @if($start->isSameDay($end))
                    {{ $market->today ? 'Today' : $start->format('D, M j') }} &nbsp; / &nbsp; {{ $clock($start) }} – {{ $clock($end) }}
                @else
                    {{ $market->dateLabel() }}
                @endif
            </span>
            <h1 id="mh-title"><a href="{{ route('marketplace.public.markets.show', $market->slug) }}">{{ $market->name }}</a></h1>
            <p>@if(filled($market->booth)){{ preg_match('/^booth\b/i', $market->booth) ? $market->booth : 'Booth '.$market->booth }} &nbsp;·&nbsp; @endif{{ $market->address }}</p>
        @else
            <span class="mh-day">{{ $approved ? now('America/New_York')->format('l, F j') : ($draft ? 'Page in review' : ucfirst($maker->status)) }}</span>
            <h1 id="mh-title">{{ $maker->name }}</h1>
            @if($maker->city)<p>{{ $maker->city }}</p>@endif
        @endif
    </div>
    <div class="mh-buttons">
        @if($approved)
            @if($market && $home['pickups'])
                <a href="{{ $ordersUrl }}&amp;pack={{ $market->id }}">@include('marketplace.partials.maker-glyph', ['glyph'=>'bag']) Pack {{ $home['pickups'] }} {{ Str::plural('pickup', $home['pickups']) }}</a>
            @elseif($home['orders'])
                <a href="{{ $ordersUrl }}&amp;open=1">@include('marketplace.partials.maker-glyph', ['glyph'=>'orders']) View {{ $home['orders'] }} {{ Str::plural('order', $home['orders']) }}</a>
            @elseif($market)
                <a href="{{ route('marketplace.public.markets.show', $market->slug) }}">@include('marketplace.partials.maker-glyph', ['glyph'=>'markets']) Market details</a>
            @else
                <a href="?tab=markets">@include('marketplace.partials.maker-glyph', ['glyph'=>'markets']) Find an event</a>
            @endif
            <a href="{{ route('marketplace.public.booth', $maker->id) }}">@include('marketplace.partials.maker-glyph', ['glyph'=>'qr']) Booth QR</a>
        @elseif($draft)
            @if($home['firstProduct'])<a href="{{ $firstProductUrl }}">@include('marketplace.partials.maker-glyph', ['glyph'=>'plus']) Add a product</a>
            @else
            <a href="{{ $editUrl }}">@include('marketplace.partials.maker-glyph', ['glyph'=>'pen']) Edit your page</a>
            @endif
            <a href="{{ route('marketplace.public.bring', $maker->id) }}">Import products</a>
        @else
            <a href="/account">My account</a>
        @endif
    </div>
    @if(!empty($photo['credit']))<small class="mh-credit">{{ $photo['credit'] }}</small>@endif
</section>
@endif
<div class="mh-sheet">
    @unless($basketPreview ?? false)
    @if($approved)
        <div class="mh-actions">
            <a href="{{ route('marketplace.public.maker.update', $maker->id) }}">@include('marketplace.partials.maker-glyph', ['glyph'=>'pen']) Post an update</a>
            <a href="{{ route('marketplace.public.maker', ['slug'=>$maker->slug, 'visitor'=>1]) }}">@include('marketplace.partials.maker-glyph', ['glyph'=>'eye']) View as visitor</a>
        </div>
    @elseif($draft)
        <p>While we review your page, you can add photos, tell your story and prepare products in private.</p>
    @endif
    @if($home['tasks'])
        <div class="mh-tasks">
            @foreach($home['tasks'] as $task)
                <a href="{{ $task['url'] }}" @class(['mh-urgent'=>$task['urgent']])>{{ $task['label'] }} </a>
            @endforeach
        </div>
    @endif
    @if($approved || $draft)
        <div class="mh-tools">
            @if($approved)<a href="{{ route('marketplace.public.selected-catalog', $maker->id) }}">@include('marketplace.partials.maker-glyph', ['glyph'=>'bag']) Shopify</a>@endif
            <a href="?tab=products">Your products</a>
            <a href="?tab=customers">Customers</a>
            @if($approved && $canPlanMarkets)<a href="?tab=booth-fees">Maker desk</a>@endif
            <a href="{{ route('marketplace.public.maker.setup', $maker->id) }}">Shop setup</a>
            @if($approved)<a href="?tab=earnings">Finances</a>@endif
        </div>
    @endif
    @endunless
    @if($approved && !($basketPreview ?? false))
        <div class="mh-pair">
            <section class="mh-card">
                @if($conversation)
                    <h2>Needs a reply</h2>
                    <a class="mh-reply" href="{{ $conversation['url'] }}">
                        <span class="mh-initial" aria-hidden="true">{{ mb_substr($conversation['name'] ?: 'Customer',0,1) }}</span>
                        <span><strong>{{ $conversation['name'] ?: 'A customer' }}</strong>{{ $conversation['excerpt'] }}</span>
                        <b>Reply</b>
                    </a>
                @else
                    <h2>Inbox</h2>
                    <a class="mh-reply" href="{{ route('marketplace.public.maker.audience', $maker->id) }}">
                        <span class="mh-initial">@include('marketplace.partials.maker-glyph', ['glyph'=>'audience'])</span>
                        <span><strong>Messages &amp; followers</strong>No replies waiting</span>

                    </a>
                @endif
            </section>
            @if($neighbor || $market)
                @php
                    $feature = $neighbor ?? $market;
                    $art = $neighbor ? $neighbor->image_url : $photo['src'];
                    $link = $neighbor ? route('marketplace.public.maker', $neighbor->slug) : route('marketplace.public.markets.show', $market->slug);
                    $thank = $neighbor ? ['neighbor'=>$neighbor->id] : ['market'=>$market->id];
                @endphp
                <section class="mh-card">
                    <h2>{{ $neighbor ? ($home['neighborAtMarket'] ? 'At your market' : 'Next door') : 'Invite your neighbors' }}</h2>
                    <div class="mh-neighbor">
                        @if($art)<a href="{{ $link }}" tabindex="-1" aria-hidden="true"><img src="{{ $art }}" width="230" height="126" alt=""></a>@endif
                        <div>
                            <a href="{{ $link }}"><strong>{{ $feature->name }}</strong></a>
                            <a href="{{ route('marketplace.public.maker.update', ['id'=>$maker->id, ...$thank]) }}">
                                @include('marketplace.partials.maker-glyph', ['glyph'=>'share']) {{ $neighbor ? 'Share their page' : 'Share this market' }}
                            </a>
                        </div>
                    </div>
                </section>
            @else
                <section class="mh-card">
                    <h2>In the neighborhood</h2>
                    <a class="mh-reply" href="{{ route('marketplace.public.markets') }}">
                        <span class="mh-initial">@include('marketplace.partials.maker-glyph', ['glyph'=>'markets'])</span>
                        <strong>Explore local markets</strong>

                    </a>
                </section>
            @endif
        </div>
    @endif
    @if($approved)
        @unless($basketPreview ?? false)
        <section class="mh-week">
            <div><h2>Last 7 days</h2><a href="{{ route('marketplace.public.maker.stats', $maker->id) }}">View maker stats </a></div>
            <dl>
                @foreach(['sales'=>'Sales', 'orders'=>'Orders', 'followers'=>'New follows', 'engagement'=>'Messages'] as $key => $label)
                    <div><dt>{{ $label }}</dt><dd>{{ $key === 'sales' ? '$'.number_format($home['stats'][$key]/100,2) : number_format($home['stats'][$key]) }}</dd></div>
                @endforeach
            </dl>
        </section>
        @endunless
        @if($maker->slug === 'modern-forestry-nmeiji')
            <a class="mh-app" href="{{ route('marketplace.public.modern-forestry.app') }}">Open Modern Forestry app</a>
        @endif
    @endif
    @if($approved || $draft)
        @php($owner = app(\App\Services\Marketplace\MarketplaceAccess::class)->identity(request()))
        @if($owner && !app(\App\Services\Marketplace\MakerPromise::class)->signed($owner,$maker))
            <form class="panel mb-maker-promise" method="post" action="{{ route('marketplace.public.maker.promise',$maker->id) }}">@csrf
                @include('marketplace.partials.maker-promise')
                <button class="button">Agree and save</button>
            </form>
        @endif
    @endif
</div>
