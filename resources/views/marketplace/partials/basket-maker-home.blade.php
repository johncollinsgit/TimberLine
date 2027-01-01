@php
    $next = $home['next'];
    $shopOwner = !request()->attributes->has('studio_maker');
    $inboxUrl = route('marketplace.public.maker.audience', $maker->id);
    $statsUrl = route('marketplace.public.maker.stats', ['id' => $maker->id, 'days' => 7]);
    $showWeek = $approved && $shopOwner;
    $workspaceHome = $shopOwner && $canPlanMarkets && \App\Services\Marketplace\MemberHome::current()?->shops->contains('id', $maker->id);
    $queue = collect($home['secondary'])->reject(fn ($task) => $workspaceHome && $draft
        && ($task['kind'] === 'profile' || ($task['kind'] === 'import' && $next['kind'] !== 'first-product')));
    $showDates = $home['attending']->isNotEmpty() || $home['applied']->isNotEmpty();
    $urgent = in_array($next['kind'], ['orders','packing','deadline','reply','review','application'],true);
@endphp
@push('head')
    @vite('resources/css/marketplace-dashboard.css')
    @if($showWeek) @vite('resources/js/marketplace-dashboard.js') @endif
@endpush
<header @class(['mb-maker-line mb-maker-title', 'md-banner'=>$showWeek])>
    <div>
        @if($showWeek)<span class="mb-maker-label">Dashboard</span>@elseif(!$workspaceHome)<span class="mb-maker-label">Maker dashboard</span>@endif
        <h1 id="mh-title">{{ $maker->name }}</h1>
    </div>
    @if($approved)
        <div class="mb-maker-actions">
            <a class="mb-maker-btn outline mb-maker-visit" href="{{ route('marketplace.public.maker', ['slug' => $maker->slug, 'visitor' => 1]) }}" aria-label="View shop">
                @include('marketplace.partials.maker-glyph', ['glyph'=>'eye']) <span>View shop</span>
            </a>
            @if($shopOwner && session('marketplace_identity'))
                @include('marketplace.partials.maker-create')
            @else
                <a class="mb-maker-btn outline" href="{{ route('marketplace.public.maker.update', $maker->id) }}">
                    @include('marketplace.partials.maker-glyph', ['glyph'=>'pen']) New post
                </a>
            @endif
        </div>
    @elseif($draft)
        <span class="mb-maker-private">In review</span>
    @endif
</header>
@if($approved && $canPlanMarkets && \App\Services\Marketplace\MakerPlusAccess::verifiedSession(request()))
    @if($directorySample = \App\Services\Marketplace\MakerEventDirectory::teaser($maker))
        @include('marketplace.partials.maker-directory-entry')
    @endif
@endif
@if($showWeek)
    @include('marketplace.partials.shop-activity')
@endif
<div @class(['mb-maker-start','md-review'=>$draft, 'md-tasks'=>$showWeek])>
    <section class="mb-maker-next" aria-labelledby="mb-next-title" data-maker-next="{{ $next['kind'] }}">
        <img src="/images/marketplace/welcome/{{ $draft ? 'maker' : 'market' }}.webp" alt="" fetchpriority="high" width="960" height="640">
        <div>
            @if($next['note'] && (!$draft || $next['note'] !== 'Page in review'))<span class="mb-maker-label">{{ $next['note'] }}</span>@endif
            <h2 id="mb-next-title">{{ $next['title'] }}</h2>
            @if($next['detail'])<p>{{ $next['detail'] }}</p>@endif
            @if($draft)<p>Private until approved{{ ($home['progress']['First product'] ?? null) === 'Saved' ? ' · First product saved' : '' }}</p>@endif
            <a class="mb-maker-btn" href="{{ $next['url'] }}" tabindex="0">@if($next['button'] === 'Connect Shopify')@include('marketplace.partials.shopify-label', ['verb' => 'Connect'])@else{{ $next['button'] }}@endif</a>
        </div>
    </section>
    @if($queue->isNotEmpty())
        <nav class="mb-maker-queue" aria-label="More for your shop">
            @foreach($queue as $task)
                <a href="{{ $task['url'] }}" data-maker-task="{{ $task['kind'] }}" tabindex="0">
                    @include('marketplace.partials.maker-glyph', ['glyph'=>$task['glyph']])
                    <span>
                        {{ $task['kind'] === 'market' ? 'Market details' : $task['title'] }}
                        @if($task['kind'] === 'market' && $market->id === $home['market']->id && $next['kind'] === 'packing')
                            @if(filled($market->address))<small>{{ $market->address }}</small>@endif
                        @elseif($task['detail'])
                            <small>{{ $task['detail'] }}@if(in_array($task['kind'], ['market', 'deadline']) && $task['note'] !== 'Your markets') · {{ $task['note'] }}@endif</small>
                        @endif
                    </span>
                    @include('marketplace.partials.maker-glyph', ['glyph'=>'next'])
                </a>
            @endforeach
        </nav>
    @endif
    @if($showWeek)
        <section class="mb-maker-week" aria-label="Shop activity">
            <a class="mb-maker-summary" href="{{ $statsUrl }}" aria-label="View maker stats for the last 7 days">
                Last 7 days @include('marketplace.partials.maker-glyph', ['glyph'=>'next'])
            </a>
            <div>
                @foreach([
                    ['Net sales', '$'.number_format($home['stats']['sales']/100, 2), $statsUrl],
                    ['Paid orders', number_format($home['stats']['orders']), $ordersUrl],
                    ['New followers', number_format($home['stats']['followers']), $inboxUrl],
                    ['Messages received', number_format($home['stats']['engagement']), $inboxUrl],
                ] as [$label, $value, $url])
                    <a href="{{ $url }}"><span>{{ $label }}</span><strong>{{ $value }}</strong></a>
                @endforeach
            </div>
        </section>
    @elseif($home['progress'] && !$draft)
        <section class="mb-maker-week mb-maker-progress" aria-label="Shop setup">
            @if($next['kind'] === 'setup')
                <span class="mb-maker-summary">Shop setup</span>
            @else
                <a class="mb-maker-summary" href="{{ route('marketplace.public.maker.setup', $maker->id) }}">
                    Shop setup @include('marketplace.partials.maker-glyph', ['glyph'=>'next'])
                </a>
            @endif
            <div>
                @foreach($home['progress'] as $label => $value)
                    <p><span>{{ $label }}</span><strong>{{ $value }}</strong></p>
                @endforeach
            </div>
        </section>
    @endif
</div>
@if($approved || $draft)
    <div @class(['mb-maker-desk', 'mb-maker-with-dates' => $showDates, 'maker-home-actions' => $workspaceHome])>
        @if($showDates) @include('marketplace.partials.maker-schedule') @endif
        <section>
            @if($approved || !$workspaceHome)
            <div class="mb-maker-line">
                <h2>Your shop</h2>
                @if($approved)
                    <a class="mb-maker-followers" href="{{ $inboxUrl }}">
                        @include('marketplace.partials.maker-glyph', ['glyph'=>'customers'])
                        {{ number_format($home['audience']) }} {{ Str::plural('follower', $home['audience']) }}
                    </a>
                @endif
            </div>
            @endif
            @php
                $tools = [['orders', 'Products', '?tab=products'], ['customers', 'Customers', '?tab=customers']];
                if ($workspaceHome && $next['kind'] !== 'first-product') {
                    array_unshift($tools, ['plus', 'Add product', $firstProductUrl]);
                }
                if ($workspaceHome && $approved) {
                    $tools[] = ['pickups', 'Pickups', route('marketplace.public.maker.dashboard', ['id'=>$maker->id,'tab'=>'pickups'])];
                }
                if ($approved) {
                    if ($shopOwner) {
                        $tools[] = ['fees', 'Finances', '?tab=earnings'];
                        $tools[] = ['bag', 'Shopify', route('marketplace.public.selected-catalog', $maker->id)];
                        $tools[] = ['markets', 'Shop setup', route('marketplace.public.maker.setup', $maker->id)];
                    }
                    $tools[] = ['audience', $workspaceHome ? 'Inbox' : 'Messages', $inboxUrl];
                }
                if ($shopOwner && (!$approved || $workspaceHome)) {
                    $tools[] = ['bag', 'Import products', route('marketplace.public.bring', $maker->id)];
                }
                if ($workspaceHome) {
                    $tools = array_filter($tools, fn ($tool) => $tool[2] !== $next['url'] && !$queue->contains('url',$tool[2]));
                }
            @endphp
            <nav class="mb-maker-tools" aria-label="Shop shortcuts">
                @foreach($tools as [$glyph, $title, $url])
                    <a href="{{ $url }}" @if($workspaceHome) data-home-task="{{ $title }}" @endif>@include('marketplace.partials.maker-glyph', ['glyph'=>$glyph]) {{ $title }}</a>
                @endforeach
            </nav>
        </section>
    </div>
    @if($workspaceHome)
        @include('marketplace.partials.maker-showcase', [
            'shopPreview' => $approved
                ? route('marketplace.public.maker', ['slug' => $maker->slug, 'visitor' => 1])
                : route('marketplace.public.maker.shop-preview', $maker->id),
        ])
    @endif
    @if($draft && $canPlanMarkets && \App\Services\Marketplace\MakerPlusAccess::verifiedSession(request()))
        <nav class="mb-maker-extras" aria-label="Market planning">
            <a href="{{ route('marketplace.public.plus.workspace', $maker->id) }}">@include('marketplace.partials.maker-glyph', ['glyph'=>'star']) Maker Plus</a>
        </nav>
    @endif
    @if($approved)
        <nav class="mb-maker-extras" aria-label="Shop management">
            @if($canPlanMarkets)
                <a href="?tab=booth-fees">Maker desk</a>
                <a href="{{ route('marketplace.public.plus.workspace', $maker->id) }}">Maker Plus</a>
            @endif
            <a href="{{ route('marketplace.public.maker.videos', $maker->id) }}">Clips &amp; videos</a>
            <a href="{{ route('marketplace.public.advertising', ['maker'=>$maker->id]) }}">Advertising</a>
            @if(!collect($home['secondary'])->contains('kind', 'booth'))
                <a href="{{ route('marketplace.public.booth', $maker->id) }}">Booth QR</a>
            @endif
        </nav>
    @endif
@endif
