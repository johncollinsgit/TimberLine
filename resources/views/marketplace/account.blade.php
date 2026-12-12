@extends('marketplace.layout')
@section('title', $joining ? 'Join Markets & Makers' : 'Your account')
@push('head') @vite('resources/js/marketplace-account.js') @endpush
@section('content')
@if(!$identity)
    <section class="account-entry" aria-labelledby="account-entry-title">
        @php($accessMode = in_array(request('access'), ['reset', 'email'], true) ? request('access') : null)
        @php($context = [...request()->only('role', 'maker', 'follow', 'security'), ...\App\Services\Marketplace\MemberSession::organizerIntent(request()->only('role', 'claim_market', 'action'))])
        <h1 id="account-entry-title">{{ $joining ? 'Create your account' : match ($accessMode) { 'reset' => 'Set or reset your password', 'email' => 'Sign in with an email link', default => 'Sign in to Markets & Makers' } }}</h1>
        @if($joining && $role === 'maker')
            <p class="account-entry-note">Start your free maker page. Choose a few favorites from your shop, or come back to add products later.</p>
        @endif
        @if($joining && !$pendingProvider)
            <nav class="sample-shops" aria-label="Try a demo before signing up">
                <a class="text-link" href="{{ route('marketplace.public.demo.soap') }}">Explore a demo soap shop</a>
                <a class="text-link" href="{{ route('marketplace.public.demo.market') }}">Try a market dashboard</a>
            </nav>
            @push('head')<style>.sample-shops{display:flex;flex-wrap:wrap;gap:.35rem 1rem;margin:.6rem 0}.sample-shops a{font-size:.94rem;padding:.35rem 0}</style>@endpush
        @endif
        @if($followMaker)
            <div class="join-follow-maker">@include('marketplace.partials.craft-avatar', ['maker' => $followMaker])<strong>Follow {{ $followMaker->name }}</strong></div>
        @endif
        @if($joining)
            <p class="account-entry-note">{{ $pendingProvider ? 'Choose your workspace to continue with '.ucfirst($pendingProvider).'.' : 'You can switch workspaces later with this same account.' }}</p>
            <form id="community-access" action="{{ route('marketplace.public.account.link') }}" method="post" class="stack">@csrf
                <input type="hidden" name="entry" value="signup">
                @foreach(Arr::except($context, 'role') as $key => $value)@if(is_scalar($value))<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endif @endforeach
                <fieldset class="workspace-choice">
                    <legend>How will you use the market?</legend><div>
                    @foreach(['customer' => 'Customer', 'maker' => 'Maker', 'market' => 'Market organizer'] as $key => $label)
                        <label><input type="radio" name="role" value="{{ $key }}" required @checked(old('role', $role) === $key)><span>{{ $label }}</span></label>
                    @endforeach
                    </div>
                    <small data-market-onboarding>Market organizers can claim a listed date or propose a new one after sign-up. The Markets &amp; Makers owner reviews access first.</small>
                </fieldset>
                @push('head')<style>.workspace-choice:not(:has(input[value="market"]:checked)) [data-market-onboarding]{display:none}</style>@endpush
                @unless($pendingProvider)
                    <label>Email address<input type="email" name="email" value="{{ old('email') }}" autocomplete="email" required></label>
                    <button class="button">Email me a link to join</button>
                    <small>Confirm your email, then choose a password.</small>
                    <div class="email-divider"><span>or</span></div>
                @endunless
                @include('marketplace.partials.social-login', ['signup' => true, 'accountForm' => true, 'onlyProvider' => $pendingProvider])
            </form>
        @elseif($accessMode)
            <p>{{ $accessMode === 'reset' ? 'We’ll email you a link to choose a password for your market account.' : 'Your link works once and expires in 15 minutes.' }}</p>
            <form method="post" class="stack" action="{{ route('marketplace.public.account.link') }}">@csrf
                @foreach($context as $key => $value)@if(is_scalar($value))<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endif @endforeach
                <input type="hidden" name="entry" value="signin">
                @if($accessMode === 'reset')<input type="hidden" name="password_setup" value="1">@endif
                <label>Email address<input type="email" name="email" value="{{ old('email') }}" autocomplete="email" required></label>
                <button class="button">{{ $accessMode === 'reset' ? 'Email me a password link' : 'Email me a sign-in link' }}</button>
            </form>
        @else
            <form method="post" class="stack" action="{{ route('marketplace.public.password.login') }}">@csrf
                @foreach($context as $key => $value)@if(is_scalar($value))<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endif @endforeach
                <label>Email address<input type="email" name="email" value="{{ old('email') }}" autocomplete="username" required></label>
                <label>Password<input type="password" name="password" autocomplete="current-password" required></label>
                <a class="text-link" href="{{ route('marketplace.public.account', [...$context, 'access' => 'reset']) }}">Forgot password?</a>
                <button class="button">Sign in</button>
            </form>
            <div class="email-divider"><span>or</span></div>
            @include('marketplace.partials.social-login', ['signIn' => true])
        @endif
        <nav class="account-entry-links" aria-label="More ways to visit">
            @if($joining || $accessMode)<a href="{{ route('marketplace.public.account', $context) }}">Back to sign in</a>@endif
            @unless($joining)
                @unless($accessMode)<a href="{{ route('marketplace.public.account', [...$context, 'access' => 'email']) }}">Email me a sign-in link</a>@endunless
                <a href="{{ route('marketplace.public.join', $context) }}">New here? Create an account</a>
            @endunless
            @if($pendingProvider)<a href="{{ route('marketplace.public.join', Arr::except($context, 'security')) }}">Other sign-up options</a>@endif
            <a href="{{ route('marketplace.public.home') }}">Browse as a guest</a>
        </nav>
    </section>
@else
<div class="page-shell customer-account">
    <header class="customer-intro">
        @if($profile?->has_photo)<img class="customer-avatar" src="{{ route('marketplace.public.account.photo') }}" alt="Your profile photo">
        @else<span class="customer-avatar craft-initial" aria-hidden="true">{{ mb_strtoupper(mb_substr($identity->name ?: $identity->email, 0, 1)) }}</span>@endif
        <div><p class="craft-kicker">Customer profile</p><h1>{{ $identity->name ?: 'Your profile' }}</h1>@if($profile?->town)<p>{{ $profile->town }}</p>@endif</div>
    </header>
    <h2 id="workspace-switch">Switch workspace</h2>
    <nav class="role-picker" aria-labelledby="workspace-switch">
        <a href="{{ route('marketplace.public.account') }}" aria-current="page">Customer account</a>
        <a href="{{ $shops->count() === 1 ? route('marketplace.public.maker.dashboard', $shops->first()->maker_id) : route('marketplace.public.sell') }}">{{ $shops->isEmpty() ? 'Set up a maker shop' : 'Maker workspace' }}</a>
        <a href="{{ route($organizes ? 'marketplace.public.organizer.dashboard' : 'marketplace.public.organizer.setup') }}">{{ $organizes ? 'Organizer workspace' : 'Set up a market' }}</a>
    </nav>
    @if($profile?->bio)<p class="customer-bio">{{ $profile->bio }}</p>@endif
    @include('marketplace.partials.market-passport')
    <p><a class="text-link" href="{{ route('marketplace.public.plus.preferences') }}">Event alerts and saved markets</a></p>
    <p><a class="text-link" href="{{ route('marketplace.public.pickup.asks') }}">Your pickup requests</a></p>
    <section aria-label="Your workspaces" class="hub-cards">
        <a href="{{ route('marketplace.public.market-life') }}"><h2>My Markets</h2><p>Saved dates, private perks and your Market Mondays emails.</p></a>
        <a href="{{ route('marketplace.public.social.hub') }}"><h2>Your community</h2><p>Friends, maker circles and invitations.</p></a>
        <a href="{{ route('marketplace.public.account.favorites') }}"><h2>Favorites &amp; Top 8</h2><p>Saved products, likes, and the makers you want to feature.</p></a>
        <a href="{{ route('marketplace.public.purchases') }}"><h2>Makers I’ve bought from</h2><p>Revisit a shop or add a purchase from a booth or another website.</p></a>
        @foreach($shops as $membership)
            <article><h2>{{ $membership->maker->name }}</h2><div class="hub-actions"><a href="{{ route('marketplace.public.maker.dashboard', $membership->maker_id) }}">Maker dashboard</a><a href="{{ route('marketplace.public.maker.stats', $membership->maker_id) }}">Stats</a></div></article>
        @endforeach
        @if($organizes)<a href="{{ route('marketplace.public.organizer.dashboard') }}"><h2>Market dashboard</h2><p>Events, applications, and your maker lineup.</p></a>@endif
    </section>
    <nav class="feed-tabs" aria-label="Your account"><a href="#following">Following ({{ $followed->total() }})</a><a href="{{ route('marketplace.public.account.messages') }}">Messages</a><a href="{{ route('marketplace.public.social.hub') }}#preferences">Customize public profile</a><a href="#profile">Edit profile</a><a href="#orders">Orders</a><a href="{{ route('marketplace.public.account.security') }}">Sign-in security</a></nav>
    <section id="following"><div class="board-heading"><h2>Your makers</h2><a href="{{ route('marketplace.public.home', ['feed' => 'following']) }}">Open following feed</a></div>
        @forelse($followed as $maker)<a class="board-maker" href="{{ route('marketplace.public.maker', $maker->slug) }}">@include('marketplace.partials.craft-avatar')<span><strong>{{ $maker->name }}</strong><small>{{ $maker->city }}</small></span></a>
            <a class="text-link" href="{{ route('marketplace.public.account.maker-messages', $maker->id) }}">Message {{ $maker->name }} or manage follower privacy</a>
        @empty<p>Follow a maker from a post or their shop to see them here.</p><a class="text-link" href="{{ route('marketplace.public.home') }}#feed">Browse the maker feed</a>@endforelse
        {{ $followed->links('marketplace.partials.pagination') }}
    </section>
    <section class="panel account-profile" id="profile"><h2>Edit your profile</h2><p>Your account details are private. You choose whether each maker can see your community name when you follow them. Choose a public name in <a class="text-link" href="{{ route('marketplace.public.social.hub') }}#preferences">community preferences</a> to connect with friends.</p>
        <form action="{{ route('marketplace.public.account.profile') }}" method="post" enctype="multipart/form-data" class="stack" data-profile-form>@csrf
            <label>Display name<input name="name" autocomplete="nickname" value="{{ old('name', $identity->name) }}" required maxlength="100"></label>
            <label>Town <small>(optional)</small><input name="town" autocomplete="address-level2" value="{{ old('town', $profile?->town) }}" maxlength="100"></label>
            <label>About you <small>(optional)</small><textarea name="bio" rows="2" maxlength="320">{{ old('bio', $profile?->bio) }}</textarea></label>
            <label>Profile photo <small>(JPEG, PNG or WebP)</small><input name="photo" type="file" accept="image/jpeg,image/png,image/webp"></label>
            <img class="customer-avatar" data-photo-preview hidden alt="New profile photo preview">
            @if($profile?->has_photo)<label class="check"><input type="checkbox" name="remove_photo" value="1"> Remove current photo</label>@endif
            <div role="status" data-photo-status></div><button class="button">Save profile</button>
        </form>
    </section>
    <section id="orders"><h2>Your orders</h2>
        <a class="button secondary" href="{{ route('marketplace.public.channel.receipts') }}">Connected Shopify store receipts</a>
        @forelse($orders as $order)<a class="order-summary panel" href="/account/orders/{{ $order->id }}"><div><strong>{{ $order->number }}</strong><p>{{ $order->created_at->format('M j, Y') }} · {{ $order->group_key === 'shipping' ? 'Shipping' : 'Market pickup' }} {{ $order->test_mode ? '· Test order' : '' }}</p></div><span>${{ number_format($order->total_cents/100,2) }}</span></a>
        @empty<p>Orders placed with this email will appear here.</p><a class="text-link" href="/shop">Shop handmade goods</a>@endforelse{{ $orders->links('marketplace.partials.pagination') }}
    </section>
    <div class="account-foot"><p>Signed in as {{ $identity->email }}.</p>@if($shops->isEmpty())<a class="text-link" href="/sell">Open a maker shop</a>@endif @unless($organizes)<a class="text-link" href="{{ route('marketplace.public.organizer.setup') }}">Manage a market</a>@endunless
        <form action="/account/logout" method="post">@csrf<button class="text-button">Sign out</button></form>
    </div>
</div>
@endif
@endsection
