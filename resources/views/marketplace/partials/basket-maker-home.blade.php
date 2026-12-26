@php
    // Use the owner's filtered work queue. Keep any other actions immediately below it.
    $queue = $home['tasks'];
    $resumeEvent = app(\App\Services\Marketplace\ApplicationHandoff::class)->resume(request(), $maker);
    $owner = app(\App\Services\Marketplace\MarketplaceAccess::class)->identity(request());
    $shopify = $owner && ($draft || $approved)
        ? app(\App\Services\Marketplace\DirectShopifyCatalog::class)->connections($maker, $owner->id)->where('status', 'preview')->first()
        : null;
    $shopifyUrl = $shopify ? route('marketplace.public.bring', ['id' => $maker->id, 'store' => $shopify->id]) : null;
    $upNext = null;
    if ($approved && $market && $home['pickups']) {
        $upNext = [$home['pickups'].' '.Str::plural('pickup', $home['pickups']).' to pack',
            $market->name.' · '.($market->today ? 'Today' : $start->format('D, M j')), 'Review orders', $ordersUrl.'&pack='.$market->id];
    } elseif ($approved && $home['orders']) {
        $upNext = [$home['orders'].' open '.Str::plural('order', $home['orders']), null, 'Review orders', $ordersUrl.'&open=1'];
    } elseif ($resumeEvent && ! ($queue[0]['urgent'] ?? false)) {
        $queue = array_filter($queue, fn ($task) => $task['url'] !== $resumeEvent['url']);
        $upNext = [$resumeEvent['label'], $draft ? 'Save a draft while we review your shop.' : null, 'Continue application', $resumeEvent['url']];
    } elseif ($shopify && ! ($queue[0]['urgent'] ?? false)) {
        $upNext = [$approved ? 'Review your Shopify products' : 'Choose your Shopify products',
            $approved ? 'Share only the items you choose.' : 'Your selection stays private during review.',
            $approved ? 'Review products' : 'Choose products', $shopifyUrl];
    } elseif ($approved && $queue) {
        $task = array_shift($queue);
        $upNext = [$task['label'], null, 'Review details', $task['url']];
    } elseif ($approved && $conversation) {
        $upNext = [$home['replies'].' '.Str::plural('conversation', $home['replies']).' awaiting a reply', null, 'Reply', $conversation['url']];
    } elseif ($market) {
        $upNext = [$market->today ? 'Market day' : 'Prepare for market', $market->name, 'Market details', route('marketplace.public.markets.show', $market->slug)];
    } elseif ($approved) {
        $upNext = ['Find your next market', null, 'Browse events', '?tab=markets'];
    } elseif ($draft) {
        $upNext = $home['firstProduct']
            ? ['Page in review', 'Start with a photo and product details.', 'Add a product', $firstProductUrl]
            : ['Page in review', 'Finish your shop in private.', 'Edit your page', $editUrl];
    } else {
        $upNext = [ucfirst($maker->status), null, 'My account', '/account'];
    }
    $shopOwner = !request()->attributes->has('studio_maker');
    $statsUrl = route('marketplace.public.maker.stats', ['id' => $maker->id, 'days' => 7]);
    $inboxUrl = route('marketplace.public.maker.audience', $maker->id);
@endphp
<header class="mb-maker-line">
    <div>
        <span class="mb-maker-label">Maker workspace</span>
        <h1 id="mh-title">{{ $maker->name }}</h1>
    </div>
    @if($approved)
        <div class="mb-maker-actions">
            <a class="mb-maker-btn outline" href="{{ route('marketplace.public.maker', ['slug' => $maker->slug, 'visitor' => 1]) }}" aria-label="View shop">
                @include('marketplace.partials.maker-glyph', ['glyph'=>'eye']) <span>View shop</span>
            </a>
            <a class="mb-maker-btn" href="{{ route('marketplace.public.maker.update', $maker->id) }}">@include('marketplace.partials.maker-glyph', ['glyph'=>'plus']) New post</a>
        </div>
    @endif
</header>
@if($approved && $shopOwner)
    <section class="mb-maker-week" aria-label="Shop activity">
        <div>
            <strong>Last 7 days</strong>
            <a href="{{ $statsUrl }}">View maker stats @include('marketplace.partials.maker-glyph', ['glyph'=>'next'])</a>
        </div>
        @foreach([
            ['Net sales', '$'.number_format($home['stats']['sales']/100, 2), 'fees', $statsUrl],
            ['Paid orders', number_format($home['stats']['orders']), 'bag', $ordersUrl],
            ['New follows', number_format($home['stats']['followers']), 'customers', $inboxUrl],
            ['Messages received', number_format($home['stats']['engagement']), 'audience', $inboxUrl],
        ] as [$label, $value, $icon, $url])
            <a href="{{ $url }}">
                @include('marketplace.partials.maker-glyph', ['glyph'=>$icon])
                <span>{{ $label }}<strong>{{ $value }}</strong></span>
            </a>
        @endforeach
    </section>
@endif
<div class="mb-maker-start">
    <section class="mb-maker-next">
        <span class="mb-maker-label">Up next</span>
        <h2>{{ $upNext[0] }}</h2>
        @if($upNext[1])<p>{{ $upNext[1] }}</p>@endif
        <a class="mb-maker-btn" href="{{ $upNext[3] }}">{{ $upNext[2] }}</a>
    </section>
    <section class="mb-maker-place">
        <img src="{{ $photo['src'] }}" alt="" fetchpriority="high" width="480" height="480">
        <div>
            @if($market)
                <span class="mb-maker-label">{{ $market->today ? 'Today’s market' : 'Next market' }}</span>
                <h2><a href="{{ route('marketplace.public.markets.show', $market->slug) }}">{{ $market->name }}</a></h2>
                <p>{{ $start->isSameDay($end) ? $start->format('M j').' · '.$clock($start).' – '.$clock($end) : $market->dateLabel() }}</p>
                <p>@if(filled($market->booth)){{ preg_match('/^booth\b/i', $market->booth) ? $market->booth : 'Booth '.$market->booth }} · @endif{{ $market->address }}</p>
            @else
                <span class="mb-maker-label">{{ $approved ? 'Your booth' : 'Your shop' }}</span>
                <h2>{{ $approved ? 'Share your shop' : ($draft ? 'Prepare your shop' : $maker->name) }}</h2>
                @if($maker->city)<p>{{ $maker->city }}</p>@endif
            @endif
            @if($approved)
                <a class="mb-maker-btn outline" href="{{ route('marketplace.public.booth', $maker->id) }}">@include('marketplace.partials.maker-glyph', ['glyph'=>'qr']) Booth QR</a>
            @elseif($draft)
                <a class="mb-maker-btn outline" href="{{ route('marketplace.public.bring', $maker->id) }}">Bring your shop</a>
            @endif
            @if(!empty($photo['credit']))<small>{{ $photo['credit'] }}</small>@endif
        </div>
    </section>
</div>
@if($queue)
    <div class="mh-tasks">
        @foreach($queue as $task)
            <a href="{{ $task['url'] }}" @class(['mh-urgent'=>$task['urgent']])>{{ $task['label'] }} @include('marketplace.partials.maker-glyph', ['glyph'=>'next'])</a>
        @endforeach
    </div>
@endif
@if($approved || $draft)
    <div @class(['mb-maker-desk' => $approved])>
        @if($approved) @include('marketplace.partials.maker-schedule') @endif
        <section>
            <div class="mb-maker-line">
                <h2>Your shop</h2>
                @if($approved)
                    <a class="mb-maker-followers" href="{{ $inboxUrl }}">
                        @include('marketplace.partials.maker-glyph', ['glyph'=>'customers'])
                        {{ number_format($home['audience']) }} {{ Str::plural('follower', $home['audience']) }}
                    </a>
                @endif
            </div>
            @php
                $tools = [['orders', 'Products', 'Edit catalog', '?tab=products']];
                if ($approved) {
                    $tools[] = ['pin', 'Find events', 'Explore markets', '?tab=markets'];
                    if ($shopOwner) {
                        $tools[] = ['fees', 'Finances', 'Sales & payouts', '?tab=earnings'];
                    }
                    $tools[] = $shopOwner
                        ? ['star', 'Maker Plus', 'Fees & deadlines', route('marketplace.public.plus.workspace', $maker->id)]
                        : ['share', 'Advertising', 'Promote your shop', route('marketplace.public.advertising', ['maker'=>$maker->id])];
                    $tools[] = ['audience', 'Messages', $home['replies'] ? $home['replies'].' awaiting reply' : 'Open inbox', $inboxUrl];
                    $tools[] = ['markets', 'Studio', 'Manage videos', route('marketplace.public.maker.videos', $maker->id)];
                } else {
                    $tools[] = ['markets', 'Shop setup', 'Prepare to sell', route('marketplace.public.maker.setup', $maker->id)];
                }
            @endphp
            <nav class="mb-maker-tools" aria-label="Shop shortcuts">
                @foreach($tools as [$glyph, $title, $detail, $url])
                    <a href="{{ $url }}">
                        <span>@include('marketplace.partials.maker-glyph', ['glyph'=>$glyph])</span>
                        <div><strong>{{ $title }}</strong><small>{{ $detail }}</small></div>
                    </a>
                @endforeach
            </nav>
        </section>
    </div>
    <nav class="mb-maker-extras" aria-label="Shop management">
        @if($shopify)<a href="{{ $shopifyUrl }}">Shopify products</a>
        @elseif($approved)<a href="{{ route('marketplace.public.selected-catalog', $maker->id) }}">Shopify</a>
        @elseif($maker->status === 'pending')<a href="{{ route('marketplace.public.channel.setup', $maker->id) }}">Shopify</a>@endif
        <a href="?tab=customers">Customers</a>
        @if($approved && $canPlanMarkets)<a href="?tab=booth-fees">Maker desk</a>@endif
        @if($approved)<a href="{{ route('marketplace.public.maker.setup', $maker->id) }}">Shop setup</a>@endif
        @if($approved && $shopOwner)<a href="{{ route('marketplace.public.advertising', ['maker'=>$maker->id]) }}">Advertising</a>@endif
    </nav>
@endif
