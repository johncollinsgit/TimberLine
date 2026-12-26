@php
    $base = route('marketplace.public.maker.dashboard', $maker->id);
    $approved = $maker->status === 'approved';
    $groups = [
        'Products & shop' => [
            'Shopify' => $approved ? route('marketplace.public.selected-catalog', $maker->id) : null,
            'Products' => $base.'?tab=products',
            'Bring your shop' => in_array($maker->status, ['pending','approved'], true) ? route('marketplace.public.bring', $maker->id) : null,
            'Shop setup' => in_array($maker->status, ['pending','approved'], true) ? route('marketplace.public.maker.setup', $maker->id) : null,
            'Pickup & shipping' => in_array($maker->status, ['pending','approved'], true) ? route('marketplace.public.maker.delivery', $maker->id) : null,
        ],
        'Profile & markets' => [
            'Maker Plus' => $approved && $canPlanMarkets ? route('marketplace.public.plus.workspace', $maker->id) : null,
            'Choose market dates' => $canPlanMarkets ? route('marketplace.public.maker.market-plan', $maker->id) : null,
            'Public profile' => route('marketplace.public.maker.profile.edit', $maker->id),
            'Maker Studio' => route('marketplace.public.maker.videos', $maker->id),
            'My booth QR sign' => $approved ? route('marketplace.public.booth', $maker->id) : null,
            'Open Modern Forestry app' => $approved && $maker->slug === 'modern-forestry-nmeiji' ? route('marketplace.public.modern-forestry.app') : null,
        ],
        'Sales & earnings' => [
            'Orders' => $base.'?tab=orders',
            'Pickups' => $base.'?tab=pickups',
            'Maker desk & booth fees' => $approved ? $base.'?tab=booth-fees' : null,
            'Customers' => $base.'?tab=customers',
            'Top Maker' => $approved && config('marketplace.top_maker_preview') && ! request()->attributes->has('studio_maker') ? route('marketplace.public.maker.quality', $maker->id) : null,
            'Maker stats' => route('marketplace.public.maker.stats', $maker->id),
            'Finances & payouts' => $base.'?tab=earnings',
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
            'My personal profile' => ! request()->attributes->has('studio_maker') && session('marketplace_identity') ? route('marketplace.public.social.me') : null,
            'Text alerts' => route('marketplace.public.plus.preferences'),
            'Sign-in security' => route('marketplace.public.account.security'),
        ],
    ];
@endphp
<div class="mh-options"><h1>Shop tools</h1><input hidden type="search" data-tool-search placeholder="Find a tool" aria-label="Find a tool"></div>
<p role="status" hidden data-tools-empty>No matching tools. Try a different word.</p>
<div class="mh-more">
    @foreach($groups as $title => $items)
        <section>
            <h2>{{ $title }}</h2>
            @foreach(array_filter($items) as $label => $url)
                <a href="{{ $url }}">{{ $label }}</a>
            @endforeach
        </section>
    @endforeach
</div>
<p>Independent makers welcome. No Everbranch subscription required.</p>
@if($plusFeature)
    @include('marketplace.plus.feature', $plusFeature)
@endif

@include('marketplace.partials.maker-rewards')
