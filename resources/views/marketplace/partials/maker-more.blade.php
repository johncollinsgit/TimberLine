@php
    $base = route('marketplace.public.maker.dashboard', $maker->id);
    $approved = $maker->status === 'approved';
    $canUsePendingPlus = $canPlanMarkets && $maker->status === 'pending' && \App\Services\Marketplace\MakerPlusAccess::verifiedSession(request());
    $groups = [
        'Quick access' => [
            'Products' => $base.'?tab=products',
            'Pickups' => $base.'?tab=pickups',
            'Maker stats' => route('marketplace.public.maker.stats', $maker->id),
            'Finances & payouts' => $base.'?tab=earnings',
            'Public profile' => route('marketplace.public.maker.profile.edit', $maker->id),
            'Clips & videos' => route('marketplace.public.maker.videos', $maker->id),
        ],
        'Products & shop' => [
            'Pickup & shipping' => in_array($maker->status, ['pending','approved'], true) ? route('marketplace.public.maker.delivery', $maker->id) : null,
            'Import products' => in_array($maker->status, ['pending','approved'], true) ? route('marketplace.public.bring', $maker->id) : null,
            'Shop setup' => in_array($maker->status, ['pending','approved'], true) ? route('marketplace.public.maker.setup', $maker->id) : null,
            'Shopify' => $approved ? route('marketplace.public.selected-catalog', $maker->id) : null,
        ],
        'Profile & markets' => [
            'Maker Plus' => $canPlanMarkets && ($approved || $canUsePendingPlus) ? route('marketplace.public.plus.workspace', $maker->id) : null,
            'Choose market dates' => $canPlanMarkets ? route('marketplace.public.maker.market-plan', $maker->id) : null,
            'Community' => session('marketplace_identity') ? route('marketplace.public.stories') : null,
            'My booth QR sign' => $approved ? route('marketplace.public.booth', $maker->id) : null,
            'Open Modern Forestry app' => $approved && $maker->slug === 'modern-forestry-nmeiji' ? route('marketplace.public.modern-forestry.app') : null,
        ],
        'Sales & earnings' => [
            'Orders' => $base.'?tab=orders',
            'Maker desk & booth fees' => $approved ? $base.'?tab=booth-fees' : null,
            'Customers' => $base.'?tab=customers',
            'Top Maker' => $approved && config('marketplace.top_maker_preview') && ! request()->attributes->has('studio_maker') ? route('marketplace.public.maker.quality', $maker->id) : null,
            'Cash box & SNAP closeout' => $approved ? route('marketplace.public.maker.closeout', $maker->id) : null,
            'Accepted terms' => $base.'?tab=agreements',
            'Selling fees' => route('marketplace.public.fees'),
            'Advertise' => $approved ? route('marketplace.public.advertising', ['maker' => $maker->id]) : null,
            'Learn about rewards' => '#maker-rewards',
        ],
        'Settings' => [
            'Business details' => $base.'?tab=business-details',
            'Shared storefronts' => $base.'?tab=storefronts',
            'Everbranch connection' => $base.'?tab=connection',
            'Switch shop' => route('marketplace.public.maker.switch'),
            'Maker account' => '/account',
            'My personal profile' => ! request()->attributes->has('studio_maker') && session('marketplace_identity') ? route('marketplace.public.social.hub').'#preferences' : null,
            'Text alerts' => route('marketplace.public.plus.preferences'),
            'Sign-in security' => route('marketplace.public.account.security'),
        ],
    ];
    $shortcuts = [
        'Products' => ['orders','catalog inventory stock variants prices add edit products'],
        'Pickups' => ['pickups','collection handoff orders'],
        'Maker stats' => ['chart','analytics sales revenue insights traffic views'],
        'Finances & payouts' => ['fees','payments bank stripe balance deposits transfers payouts'],
        'Public profile' => ['eye','storefront bio shop photos business profile'],
        'Clips & videos' => ['video','studio upload film reels shorts youtube'],
    ];
    $aliases = [
        'Import products' => 'website catalog csv add shopify squarespace',
        'Pickup & shipping' => 'delivery address package deadlines fulfillment',
        'Text alerts' => 'sms notifications reminders',
        'Sign-in security' => 'password login',
        'Maker Plus' => 'subscription deadlines planner applications assistant',
        'Choose market dates' => 'events calendar',
        'Maker account' => 'personal settings home',
    ];
@endphp
<div class="mh-options"><h1>Shop tools</h1><input hidden type="search" data-tool-search placeholder="Find a tool" aria-label="Find a tool"></div>
<p role="status" hidden data-tools-empty>No matching tools. Try a different word.</p>
<div class="mh-more">
    @foreach($groups as $title => $items)
        <section @if($title === 'Quick access') class="mh-tool-grid" aria-label="Quick access" @endif>
            @if($title !== 'Quick access')<h2>{{ $title }}</h2>@endif
            @foreach(array_filter($items) as $label => $url)
                <a href="{{ $url }}" @if($label === 'Finances & payouts') aria-label="{{ $label }}" @endif data-terms="{{ $shortcuts[$label][1] ?? $aliases[$label] ?? '' }}">
                    @isset($shortcuts[$label])
                        @include('marketplace.partials.maker-glyph', ['glyph'=>$shortcuts[$label][0]])
                    @endisset
                    <span>{{ $label === 'Finances & payouts' ? 'Finances' : $label }}</span>
                </a>
            @endforeach
        </section>
    @endforeach
</div>
<p class="mh-tool-note">No Everbranch subscription required.</p>
@if($plusFeature)
    @include('marketplace.plus.feature', $plusFeature)
@endif

@include('marketplace.partials.maker-rewards')
