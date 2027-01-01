@php
    $isLiveShop = $maker->status === 'approved';
    $profileUrl = route('marketplace.public.maker.profile.edit', $maker->id);
    $deskLinks = [
        'Manage' => [
            'home' => ['home', 'Dashboard', $base],
            'products' => ['orders', 'Products', $base.'?tab=products'],
            'customers' => ['customers', 'Customers', $base.'?tab=customers'],
            'orders' => ['bag', 'Orders', $base.'?tab=orders'],
            'pickups' => $isLiveShop ? ['pickups', 'Pickups', $base.'?tab=pickups'] : null,
            'markets' => ['markets', 'Find markets', $base.'?tab=markets'],
            'directory' => $isLiveShop && app(\App\Services\Marketplace\MarketplaceAccess::class)->canPlanMarketDates(request(), $maker) && \App\Services\Marketplace\MakerPlusAccess::verifiedSession(request()) && \App\Services\Marketplace\MakerEventDirectory::inBeta($maker)
                ? ['star', 'Event directory', app(\App\Services\Marketplace\MakerPlusAccess::class)->planningActive($maker)
                    ? route('marketplace.public.plus.directory', $maker->id) : $base.'#event-directory'] : null,
            'applications' => $isLiveShop && config('marketplace.applications') && !request()->attributes->has('studio_maker')
                ? ['fees', 'My applications', route('marketplace.public.assistant.index',$maker->id)] : null,
            'audience' => $isLiveShop ? ['audience', 'Inbox', route('marketplace.public.maker.audience', $maker->id)] : null,
            'earnings' => $isLiveShop ? ['fees', 'Finances', $base.'?tab=earnings'] : null,
        ],
        'Storefront' => [
            'profile' => ['pen', 'Business profile', $profileUrl],
            'photos' => ['star', 'Shop photos', $profileUrl.'#gallery'],
            'videos' => $isLiveShop && !request()->attributes->has('studio_maker') ? ['video', 'Clips & videos', route('marketplace.public.maker.videos', $maker->id)] : null,
            'posts' => $isLiveShop ? ['share', 'New post', route('marketplace.public.maker.update', $maker->id)] : null,
            'launch' => ['pickups', 'Shop setup', route('marketplace.public.maker.setup', $maker->id)],
            'more' => ['more', 'All tools', $base.'?tab=more'],
        ],
    ];
@endphp
<aside class="maker-sidebar" aria-label="Manage your business">
    <a class="maker-side-preview" href="{{ $shopPreview }}">
        <span>{{ $maker->name }}</span>
        <strong>@include('marketplace.partials.maker-glyph', ['glyph'=>'eye']) {{ $isLiveShop ? 'Shopper view' : 'Preview shop' }}</strong>
    </a>
    @foreach($deskLinks as $group => $entries)
        <nav aria-label="{{ $group }}">
            <h2>{{ $group }}</h2>
            @foreach(array_filter($entries) as $key => [$icon, $text, $href])
                <a href="{{ $href }}" @if($key === $activeTab) aria-current="page" @endif>
                    @include('marketplace.partials.maker-glyph', ['glyph' => $icon]) {{ $text }}
                </a>
            @endforeach
        </nav>
    @endforeach
    <div class="maker-side-person">
        <a href="{{ route('marketplace.public.stories') }}" data-home-community>@include('marketplace.partials.maker-glyph', ['glyph'=>'community']) Community</a>
        <a href="{{ route('marketplace.public.social.hub').'#preferences' }}">@include('marketplace.partials.maker-glyph', ['glyph'=>'customers']) Personal profile</a>
        <button type="button" data-welcome-replay hidden>@include('marketplace.partials.maker-glyph', ['glyph'=>'star']) Replay welcome</button>
    </div>
</aside>
