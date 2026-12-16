@extends('marketplace.layout')
@section('title', $joining ? 'Join Markets & Makers' : 'Your account')
@push('head') @vite('resources/js/marketplace-account.js') @endpush
@section('content')
@if(!$identity)
    @if($joining && !$joinPath)
    <section class="account-entry join-paths" aria-labelledby="account-entry-title">
        <h1 id="account-entry-title">What brings you here?</h1>
        <p class="account-entry-note">{{ $pendingProvider ? 'Choose how to join with '.ucfirst($pendingProvider).'.' : 'One account. You can switch later.' }}</p>
        <nav class="join-path-list" aria-label="Choose how to join">
            @foreach([
                ['shopper', 'customer', 'Shopper', 'Save finds and plan market days.', ['market', 'maker', 'follow']],
                ['maker', 'maker', 'Maker', 'Bring your shop or start a new one.', ['via', 'event']],
                ['organizer', 'market', 'Market organizer', 'Claim a market or add a date.', ['claim_market', 'action', 'via']],
            ] as [$pathKey, $photo, $label, $hint, $keys])
                <a class="join-path-card" href="{{ route('marketplace.public.join.path', ['path' => $pathKey, 'provider' => $pendingProvider, ...request()->only($keys)]) }}">
                    <img src="/images/marketplace/welcome/{{ $photo }}.webp" width="76" height="76" alt="">
                    <span><strong>{{ $label }}</strong>{{ $hint }}</span>
                </a>
            @endforeach
        </nav>
        <nav class="account-entry-links"><a href="{{ route('marketplace.public.account') }}">Already have an account? Sign in</a><a href="{{ route('marketplace.public.home') }}">Browse first</a></nav>
    </section>
    @else
    <section class="account-entry" aria-labelledby="account-entry-title">
        @php($accessMode = in_array(request('access'), ['reset', 'email'], true) ? request('access') : null)
        @php($context = array_filter(['role' => $role, ...request()->only('maker', 'follow', 'security'), ...\App\Services\Marketplace\MemberSession::organizerIntent(['role' => $role, ...request()->only('claim_market', 'action')]), ...\App\Services\Marketplace\MemberSession::marketIntent(request()->only('market'))]))
        <h1 id="account-entry-title">{{ $joining ? match ($role) { 'customer' => 'Join as a Shopper', 'maker' => 'Start your maker page', 'market' => 'Organize a market', default => 'Create your account' } : match ($accessMode) { 'reset' => 'Set or reset your password', 'email' => 'Sign in with an email link', default => 'Sign in to Markets & Makers' } }}</h1>
        @if($joining)
            <p class="account-entry-note">{{ match ($role) {
                'customer' => 'Follow the makers you love, plan market visits and keep your purchases together.',
                'maker' => 'Connect your shop, then choose exactly which products to bring over.',
                'market' => 'Claim an event or propose a date. Your organizer access is verified before setup.',
                default => 'One account can use more than one workspace.'
            } }}</p>
            @if(!$pendingProvider && $role !== 'customer')
                <a class="join-demo-link" href="{{ $role === 'market' ? route('marketplace.public.demo.market') : route('marketplace.public.demo.soap') }}">{{ $role === 'market' ? 'Preview a market workspace' : 'Explore a demo soap shop' }}</a>
            @endif
        @endif
        @if($followMaker)
            <div class="join-follow-maker">@include('marketplace.partials.craft-avatar', ['maker' => $followMaker])<strong>Follow {{ $followMaker->name }}</strong></div>
        @endif
        @if($joining)
            @if($pendingProvider)<p class="account-entry-note">Continue with {{ ucfirst($pendingProvider) }} to finish joining as a {{ $role === 'customer' ? 'Shopper' : ($role === 'market' ? 'market organizer' : 'Maker') }}.</p>@endif
            @if($role === 'customer' && !$pendingProvider && \App\Services\Marketplace\CommunityLogin::available('facebook'))
                <form class="shopper-facebook" method="post" action="{{ route('marketplace.public.join.oauth', ['shopper', 'facebook']) }}">
                    @csrf
                    @foreach(Arr::only($context, ['market','maker','follow']) as $key => $value)@if(is_scalar($value))<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endif @endforeach
                    @include('marketplace.partials.social-login', ['signup' => true, 'accountForm' => true, 'onlyProvider' => 'facebook'])
                </form>
            @endif
            <form id="community-access" action="{{ route('marketplace.public.join.submit', ['path' => $joinPath]) }}" method="post" class="stack">@csrf
                <input type="hidden" name="entry" value="signup">
                <input type="hidden" name="role" value="{{ $role }}">
                @foreach(Arr::except($context, ['role']) as $key => $value)@if(is_scalar($value))<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endif @endforeach
                @if($role === 'maker')<input type="hidden" name="maker_guide" value="1">@endif
                @unless($pendingProvider)
                    <label>Email address<input type="email" name="email" value="{{ old('email') }}" autocomplete="email" required></label>
                    <button class="button">Continue with email</button>
                    <small>Check your email to set a password.</small>
                @endunless
                @include('marketplace.partials.social-login', ['signup' => true, 'accountForm' => true, 'onlyProvider' => $pendingProvider, 'hideFacebook' => $role === 'customer' && !$pendingProvider])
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
            @include('marketplace.partials.social-login', ['signIn' => true])
        @endif
        <nav class="account-entry-links" aria-label="More ways to visit">
            @if($joining)<a href="{{ route('marketplace.public.join') }}">Change role</a>@endif
            @if($joining || $accessMode)<a href="{{ route('marketplace.public.account', $context) }}">Back to sign in</a>@endif
            @unless($joining)
                @unless($accessMode)<a href="{{ route('marketplace.public.account', [...$context, 'access' => 'email']) }}">Email me a sign-in link</a>@endunless
                <a href="{{ route('marketplace.public.join', $context) }}">New here? Create an account</a>
            @endunless
            @if($pendingProvider)<a href="{{ route('marketplace.public.join', Arr::except($context, 'security')) }}">Other sign-up options</a>@endif
            <a href="{{ route('marketplace.public.home') }}">Browse first</a>
        </nav>
    </section>
    @endif
@else
<div class="page-shell customer-account">
    <header class="customer-intro">
        @if($profile?->has_photo)<img class="customer-avatar" src="{{ route('marketplace.public.account.photo') }}" alt="Your profile photo">
        @else<span class="customer-avatar craft-initial" aria-hidden="true">{{ mb_strtoupper(mb_substr($identity->name ?: $identity->email, 0, 1)) }}</span>@endif
        <div><p class="craft-kicker">Shopper profile</p><h1>{{ $identity->name ?: 'Your profile' }}</h1>@if($profile?->town)<p>{{ $profile->town }}</p>@endif</div>
    </header>
    @if($shops->isNotEmpty())
        <section class="ms-account" aria-label="Maker tools">
            @if($shops->count() > 1)
                <a class="button" href="{{ route('marketplace.public.maker.switch') }}">Switch shops</a>
                <span>Choose from your {{ $shops->count() }} maker pages.</span>
            @else
                @php($shop = $shops->first())
                <h2>{{ $shop->name }}</h2>
                <a class="button" href="{{ $makerHome }}">Maker dashboard</a>
                @if($shop->status === 'approved')<a class="text-link" href="{{ route('marketplace.public.selected-catalog', $shop->id) }}">Shopify</a>@endif
                <a class="text-link" href="{{ route('marketplace.public.maker.stats', $shop->id) }}">Stats</a>
            @endif
        </section>
    @endif
    @if(array_sum(Arr::only($activity, ['products','markets','pickups'])))
        @include('marketplace.partials.shopper-counts')
    @endif
    @if($interests->isNotEmpty())
        <nav class="shopper-picks" aria-label="Shop your interests">
            @foreach($interests as $slug=>$name)<a href="{{ route('marketplace.public.shop.category',$slug) }}">{{ $name }}</a>@endforeach
        </nav>
    @endif
    @if($activity['plans']->isNotEmpty())
        <a class="shopper-plan" href="{{ route('marketplace.public.market-life') }}"><strong>✓ Going · {{ $activity['plans']->first()->name }}</strong> {{ $activity['plans']->first()->dateLabel() }}</a>
    @endif
    <details id="profile" class="panel account-profile" @if(($shops->isEmpty() && (!$profile || !$identity->name)) || $errors->any()) open @endif>
        <summary>{{ $profile && $identity->name ? 'Edit your profile' : 'Make it yours' }}</summary>
        <form action="{{ route('marketplace.public.account.profile') }}" method="post" enctype="multipart/form-data" class="stack" data-profile-form>@csrf
            <label>Display name<input name="name" autocomplete="nickname" value="{{ old('name', $identity->name) }}" required maxlength="100"></label>
            @if($categories->isNotEmpty())
                <fieldset class="interest-picker"><legend>What do you love?</legend>
                    <input type="hidden" name="interest_picker" value="1">
                    @foreach($categories as $slug=>$name)
                        <label><input type="checkbox" name="interests[]" value="{{ $slug }}" @checked(in_array($slug, (array)old('interests', old('interest_picker') ? [] : $interests->keys()->all()), true))>{{ $name }}</label>
                    @endforeach
                </fieldset>
            @endif
            <details class="profile-extras" @if($errors->hasAny(['town','bio','photo'])) open @endif>
            <summary>Photo, town &amp; bio</summary>
            <label>Town<input name="town" autocomplete="address-level2" value="{{ old('town', $profile?->town) }}" maxlength="100"></label>
            <label>About you<textarea name="bio" rows="2" maxlength="320">{{ old('bio', $profile?->bio) }}</textarea></label>
            <label>Profile photo <small>(JPEG, PNG or WebP)</small><input name="photo" type="file" accept="image/jpeg,image/png,image/webp"></label>
            <img class="customer-avatar" data-photo-preview hidden alt="New profile photo preview">
            @if($profile?->has_photo)<label class="check"><input type="checkbox" name="remove_photo" value="1"> Remove current photo</label>@endif
            <div role="status" data-photo-status></div>
            </details>
            <button class="button">Save profile</button>
        </form>
    </details>
    <details class="shopper-switch"><summary id="workspace-switch">Switch workspace</summary>
    <nav class="role-picker" aria-labelledby="workspace-switch">
        <a href="{{ route('marketplace.public.account') }}" aria-current="page">Shopper account</a>
        <a href="{{ $makerHome }}">{{ $shops->isEmpty() ? 'Set up a maker shop' : 'Maker workspace' }}</a>
        <a href="{{ route($organizes ? 'marketplace.public.organizer.dashboard' : 'marketplace.public.organizer.setup') }}">{{ $organizes ? 'Organizer workspace' : 'Set up a market' }}</a>
    </nav>
    </details>
    @if($activity['top']->isNotEmpty())
        <section class="shopper-history">
            <h2>Most purchased</h2>
            @foreach($activity['top'] as $item)
                <div><span>{{ $item['title'] }}
                    @if($shop = $activity['makers']->get($item['maker_id']))<a href="{{ route('marketplace.public.maker', $shop->slug) }}">{{ $shop->name }}</a>@endif
                </span><b>× {{ $item['units'] }}</b></div>
            @endforeach
        </section>
    @endif
    @if($activity['visits']->isNotEmpty())
        <details class="shopper-history"><summary>Markets visited</summary>
            @foreach($activity['visits'] as $event)
                <div><a href="{{ route('marketplace.public.markets.show', $event->slug) }}">{{ $event->name }} · {{ $event->dateLabel() }}</a></div>
            @endforeach
        </details>
    @endif
    @if($profile?->bio)<p class="customer-bio">{{ $profile->bio }}</p>@endif
    <section aria-label="Your workspaces" class="hub-cards">
        <a id="orders" href="{{ route('marketplace.public.account.orders') }}"><h2>Your orders</h2></a>
        <a href="{{ route('marketplace.public.market-life') }}"><h2>My Markets</h2></a>
        <a href="{{ route('marketplace.public.social.hub') }}"><h2>Your community</h2></a>
        <a href="{{ route('marketplace.public.account.favorites') }}"><h2>Favorites &amp; Top 8</h2></a>
        <a href="{{ route('marketplace.public.purchases') }}"><h2>Makers I’ve bought from</h2></a>
        @if($organizes)<a href="{{ route('marketplace.public.organizer.dashboard') }}"><h2>Market dashboard</h2><p>Events, applications, and your maker lineup.</p></a>@endif
    </section>
    <nav class="feed-tabs" aria-label="Your account"><a href="#following">Following ({{ $followed->total() }})</a><a href="{{ route('marketplace.public.account.messages') }}">Messages</a><a href="{{ route('marketplace.public.social.hub') }}#preferences">Customize public profile</a><a href="#profile">Edit profile</a><a href="#orders">Orders</a><a href="{{ route('marketplace.public.account.security') }}">Sign-in security</a></nav>
    @include('marketplace.partials.market-passport')
    <p><a class="text-link" href="{{ route('marketplace.public.plus.preferences') }}">Event alerts and saved markets</a></p>
    <p><a class="text-link" href="{{ route('marketplace.public.pickup.asks') }}">Your pickup requests</a></p>
    <section id="following"><div class="board-heading"><h2>Your makers</h2><a href="{{ route('marketplace.public.home', ['feed' => 'following']) }}">Open following feed</a></div>
        @forelse($followed as $maker)<a class="board-maker" href="{{ route('marketplace.public.maker', $maker->slug) }}">@include('marketplace.partials.craft-avatar')<span><strong>{{ $maker->name }}</strong><small>{{ $maker->city }}</small></span></a>
            <a class="text-link" href="{{ route('marketplace.public.account.maker-messages', $maker->id) }}">Message {{ $maker->name }} or manage follower privacy</a>
        @empty<p>Follow a maker from a post or their shop to see them here.</p><a class="text-link" href="{{ route('marketplace.public.home') }}#feed">Browse the maker feed</a>@endforelse
        {{ $followed->links('marketplace.partials.pagination') }}
    </section>
    <div class="account-foot"><p>Signed in as {{ $identity->email }}.</p>@if($shops->isEmpty())<a class="text-link" href="/sell">Open a maker shop</a>@endif @unless($organizes)<a class="text-link" href="{{ route('marketplace.public.organizer.setup') }}">Manage a market</a>@endunless
        <form action="/account/logout" method="post">@csrf<button class="text-button">Sign out</button></form>
    </div>
</div>
@endif
@endsection
