@extends('marketplace.layout')
@section('title', $joining ? (($basketPreview ?? false) ? 'Join' : 'Join Markets & Makers') : 'Your account')
@push('head') @vite('resources/js/marketplace-account.js') @endpush
@section('content')
@if(!$identity)
    @if(!$joining && ($step = session('email_step')) && is_string(old('email')))
    <section class="account-entry mail-step" aria-labelledby="account-entry-title">
        <h1 id="account-entry-title">Check your inbox</h1>
        @if($step['path'])
            <p class="account-entry-note">Open the link sent to <strong>{{ old('email') }}</strong> within 15 minutes to set your password.</p>
        @else
            <p class="account-entry-note">If you have an account, look for a message at <strong>{{ old('email') }}</strong>. The link works once and expires in 15 minutes.</p>
            <p>{{ $step['access'] === 'reset' ? 'Open the link to confirm your email and choose a password.' : 'Open the link and confirm your sign-in.' }}</p>
        @endif
        <p>Can’t find it? Check your spam folder.</p>
        <form action="{{ $step['path'] ? route('marketplace.public.join.submit', $step['path']) : route('marketplace.public.account.link') }}" method="post" class="stack">
            @csrf
            @foreach($step['context'] as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
            <input type="hidden" name="email" value="{{ old('email') }}">
            @unless($step['path'])<input type="hidden" name="entry" value="signin">@endunless
            @if($step['access'] === 'reset')<input type="hidden" name="password_setup" value="1">@endif
            <button class="button">Send another link</button>
        </form>
        <nav class="account-entry-links">
            <a href="{{ $step['path'] ? route('marketplace.public.join.path', ['path'=>$step['path'], ...$step['context']]) : route('marketplace.public.account', [...$step['context'], 'access'=>$step['access']]) }}">Use a different email</a>
            <a href="{{ route('marketplace.public.account', $step['context']) }}">Back to sign in</a>
            @unless($step['path'])<a href="{{ route('marketplace.public.join', $step['context']) }}">{{ ($basketPreview ?? false) ? 'Create an account' : 'New here? Create an account' }}</a>@endunless
        </nav>
    </section>
    @elseif($joining && !$joinPath)
    <section class="account-entry join-paths" aria-labelledby="account-entry-title">
        <h1 id="account-entry-title">What brings you here?</h1>
        <p class="account-entry-note">{{ $pendingProvider ? 'Choose how to join with '.ucfirst($pendingProvider).'.' : 'One account. You can switch later.' }}</p>
        <nav class="join-path-list" aria-label="Choose how to join">
            @foreach([
                ['shopper', 'customer', 'Shopper', 'Save finds and plan market days.', ['market', 'maker', 'follow', 'return_item', 'return_store', 'return_clip', 'return_to']],
                ['maker', 'maker', 'Maker', 'Bring your shop or start a new one.', ['via', 'event', 'market']],
                ['organizer', 'market', 'Market organizer', 'Claim a market or add a date.', ['claim_market', 'action', 'via']],
            ] as [$pathKey, $photo, $label, $hint, $keys])
                <a class="join-path-card" href="{{ route('marketplace.public.join.path', ['path' => $pathKey, 'provider' => $pendingProvider, ...request()->only($keys)]) }}">
                    <img src="/images/marketplace/welcome/{{ $photo }}.webp" width="76" height="76" alt="">
                    <span><strong>{{ $label }}</strong>{{ $hint }}</span>
                </a>
            @endforeach
        </nav>
        <nav class="account-entry-links join-return"><a class="account-sign-in" href="{{ route('marketplace.public.account', request()->only(['role','claim_market','maker','market','follow','return_item','return_store','return_clip','return_to'])) }}">@include('marketplace.partials.icon', ['name'=>'user']) Sign in</a><a href="{{ route('marketplace.public.home') }}">Browse first</a></nav>
    </section>
    @else
    @php($makerInvitation = $joining && $role === 'maker' && request()->query('via') === 'invite')
    @php($organizerCard = $joining && $role === 'market' && request()->query('via') === 'invite' && !$pendingProvider)
    @php($context = array_filter(['role' => $role, ...$makerClaim, ...request()->only('maker', 'follow', 'security'), ...\App\Services\Marketplace\MemberSession::organizerIntent(['role' => $role, ...request()->only('claim_market', 'action')]), ...\App\Services\Marketplace\MemberSession::shopperIntent(request()->only(\App\Services\Marketplace\MemberSession::SHOPPER_DESTINATIONS))]))
    @if($joining && $role === 'maker' && !$makerClaim && !$makerInvitation && !$pendingProvider && !$followMaker
        && !config('marketplace.maker_provider_signup') && \App\Services\Marketplace\MarketplaceBrand::tent())
        @include('marketplace.partials.maker-introduction')
    @else
    <section @class(['account-entry', 'maker-invite-entry' => $makerInvitation || $organizerCard]) aria-labelledby="account-entry-title">
        @if($makerInvitation)
            <img class="maker-invite-art" src="/images/marketplace/pottery-workbench.webp" alt="" width="1140" height="760" fetchpriority="high">
        @elseif($organizerCard)
            <img class="maker-invite-art" src="/images/marketplace/welcome/market.webp" alt="" fetchpriority="high">
        @endif
        <div>
        @php($accessMode = in_array(request('access'), ['reset', 'email'], true) ? request('access') : null)
        <h1 id="account-entry-title">{{ $joining ? match ($role) { 'customer' => 'Join as a Shopper', 'maker' => $makerClaim ? 'Claim your maker page' : 'Start your maker page', 'market' => 'Organize a market', default => 'Create your account' } : match ($accessMode) { 'reset' => 'Set or reset your password', 'email' => 'Sign in with an email link', default => ($basketPreview ?? false) ? 'Sign in' : 'Sign in to Markets & Makers' } }}</h1>
        @if($makerClaim)
            <p class="account-entry-note">After signing in, you’ll return to the listing to request an ownership review.</p>
        @elseif($resumingPayouts)
            <p class="account-entry-note">Sign in to return to payout setup.</p>
        @elseif($returnItem)
            <p class="account-entry-note">You’ll return to <strong>{{ $returnItem->title }}@if(filled($returnItem->variant_label)) · {{ $returnItem->variant_label }}@endif</strong>.</p>
        @elseif(isset($context['return_clip']) && !$followMaker)
            <p class="account-entry-note">You’ll return to this clip.</p>
        @elseif(isset($context['return_to']) && $role === 'customer' && !$followMaker)
            <p class="account-entry-note">{{ match (Str::before($context['return_to'], '-')) {
                'bag' => 'You’ll return to your bag after signing in.',
                'people' => 'After signing in, you can find friends in the community.',
                'inbox' => 'Sign in to open your messages.',
                'orders' => 'Sign in to see your orders.',
                'circle' => 'Sign in to return to the circle.',
                'questions' => 'Sign in to return to market Q&A.',
                'receipt' => 'Sign in to see your receipt.',
                'posts' => 'Sign in to continue your draft.',
                'again' => 'Shop again · Check today’s prices and availability.',
                'reviews' => 'Sign in to see your reviews.',
                'review', 'reviewed' => 'Sign in to return to your review.',
                'top' => 'Sign in to get back to your Top 8.',
                'film' => 'You’ll return to this video’s comments.',
                'following' => 'You’ll return to Following.',
                'favorites' => 'Sign in to see your favorites.',
                'profile' => 'You’ll return to this profile.',
                default => 'You’ll return to the discussion.',
            } }}</p>
        @elseif($joining && !$followMaker)
            <p class="account-entry-note">{{ match ($role) {
                'customer' => 'Follow the makers you love, plan market visits and keep your purchases together.',
                'maker' => match (true) {
                    $makerInvitation => 'Sell your work and find markets.',
                    $basketPreview ?? false => 'Start with a product photo or bring products from an existing shop.',
                    default => 'Connect your shop, then choose exactly which products to bring over.',
                },
                'market' => 'Claim a market or propose a date. We review requests before publishing.',
                default => 'One account can use more than one workspace.'
            } }}</p>
            @if(!$pendingProvider && in_array($role, ['market', 'customer'], true) && $marketBrand::tent())
                @include('marketplace.partials.join-film')
            @endif
            @if(!$pendingProvider && $role !== 'customer' && !$makerInvitation)
                <a class="join-demo-link" href="{{ $role === 'market' ? route('marketplace.public.demo.market') : route('marketplace.public.demo.soap') }}">
                    @include('marketplace.partials.icon', ['name' => $role === 'market' ? 'pin' : 'bag'])
                    {{ $role === 'market' ? 'Preview a market workspace' : 'Explore a demo soap shop' }}
                </a>
            @endif
        @endif
        @if($joining && $role === 'maker' && !$pendingProvider && !$makerClaim)
            @include('marketplace.partials.founder-welcome', ['welcome' => \App\Services\Marketplace\MakerWelcome::card()])
        @endif
        @if($followMaker)
            <div class="join-follow-maker">@include('marketplace.partials.craft-avatar', ['maker' => $followMaker])<strong>Follow {{ $followMaker->name }}</strong></div>
        @endif
        @php($makerEntry = $role === 'maker' && !$makerClaim && !$pendingProvider && ($joining || !$accessMode) && empty($context['security']) && !$resumingPayouts)
        @if($makerEntry && (!$joining || config('marketplace.maker_provider_signup')) && !session('maker_email_recovery'))
            @include('marketplace.partials.maker-login', ['entry' => $joining ? 'signup' : 'signin', 'context' => $context])
        @endif
        @if($joining)
            @if($pendingProvider)<p class="account-entry-note">Continue with {{ ucfirst($pendingProvider) }} to finish joining as a {{ $role === 'customer' ? 'Shopper' : ($role === 'market' ? 'market organizer' : 'Maker') }}.</p>@endif
            @if($role === 'customer' && !$pendingProvider && \App\Services\Marketplace\CommunityLogin::available('facebook'))
                <form class="shopper-facebook" method="post" action="{{ route('marketplace.public.join.oauth', ['shopper', 'facebook']) }}">
                    @csrf
                    @foreach(Arr::only($context, ['market','maker','follow','return_item','return_store','return_clip','return_to']) as $key => $value)@if(is_scalar($value))<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endif @endforeach
                    @include('marketplace.partials.social-login', ['signup' => true, 'accountForm' => true, 'onlyProvider' => 'facebook'])
                </form>
            @endif
            @include('marketplace.partials.join-form')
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
                <div class="password-actions"><a class="text-link" href="{{ route('marketplace.public.account', [...$context, 'access' => 'reset']) }}">Forgot password?</a>
                    <button type="button" data-password-toggle hidden>Show password</button>
                </div>
                <button class="button">{{ $followMaker ? 'Sign in and follow' : 'Sign in' }}</button>
            </form>
            @unless($makerEntry)@include('marketplace.partials.social-login', ['signIn' => true])@endunless
        @endif
        <nav @class(['account-entry-links', 'join-options' => $joining && !$pendingProvider]) aria-label="More ways to visit">
            @if($joining && !$makerInvitation)<a href="{{ route('marketplace.public.join', ['provider'=>$pendingProvider]) }}">Change role</a>@endif
            @if($joining || $accessMode)<a @class(['account-sign-in' => !$makerInvitation, 'button secondary' => $makerInvitation]) href="{{ route('marketplace.public.account', $context) }}">{{ $joining ? 'Sign in' : 'Back to sign in' }}</a>@endif
            @unless($joining)
                @unless($accessMode)<a href="{{ route('marketplace.public.account', [...$context, 'access' => 'email']) }}">Email me a sign-in link</a>@endunless
                <a href="{{ route('marketplace.public.join', $context) }}">{{ ($basketPreview ?? false) ? 'Create an account' : 'New here? Create an account' }}</a>
            @endunless
            @if($pendingProvider)<a href="{{ route('marketplace.public.join', Arr::except($context, 'security')) }}">Other sign-up options</a>@endif
            <a href="{{ route('marketplace.public.home') }}">Browse first</a>
            @if($makerInvitation)<a href="{{ route('marketplace.public.get-app') }}">Get the app</a>@endif
        </nav>
        </div>
    </section>
    @endif
    @endif
@else
<div class="page-shell customer-account mm-account">
    <nav class="ac-identity" aria-label="Your account">
        <a class="account-portrait" href="#profile" aria-label="Edit profile photo">
            @if($profile?->has_photo)<img class="customer-avatar" src="{{ route('marketplace.public.account.photo') }}" alt="Your profile photo" data-portrait>@endif
            <span class="customer-avatar craft-initial" aria-hidden="true" @if($profile?->has_photo) hidden @endif>{{ mb_strtoupper(mb_substr($identity->name ?: $identity->email, 0, 1)) }}</span>
        </a>
        <div><h1>{{ $identity->name ?: 'Your account' }}</h1>
            <a href="{{ route('marketplace.public.social.me') }}">My profile @include('marketplace.partials.maker-glyph',['glyph'=>'next'])</a>
        </div>
        <a class="ac-settings-jump" href="#settings">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M3 7h4m6 0h8M3 17h8m6 0h4"/><circle cx="10" cy="7" r="3"/><circle cx="14" cy="17" r="3"/></svg> Settings
        </a>
    </nav>
    @if($shops->isNotEmpty())
        @php($currentShop = $memberHome->shop)
        <section class="ac-shop" aria-label="Maker tools">
            <div class="ac-hero">
                <div>
                    <h2>{{ $currentShop?->name ?? 'Your shops' }}</h2>
                    <a class="ac-launch" href="{{ $makerHome }}">
                        @include('marketplace.partials.maker-glyph',['glyph'=>'markets'])
                        {{ $currentShop ? 'Maker workspace' : 'Choose a shop' }}
                    </a>
                </div>
                @if($shops->count() > 1 && $currentShop)
                    <a class="ac-switch" href="{{ route('marketplace.public.maker.switch') }}">Switch shops</a>
                @endif
            </div>
            @if($currentShop)
                <nav aria-label="Shop shortcuts" class="ac-quick">
                    @foreach(['orders'=>['bag','Orders'], 'products'=>['orders','Products'], 'markets'=>['markets','Markets']] as $tab=>[$glyph,$title])
                        <a href="{{ $makerHome }}?tab={{ $tab }}">@include('marketplace.partials.maker-glyph')<span>{{ $title }}</span></a>
                    @endforeach
                    @if($currentShop->status === 'approved')
                        <a href="{{ route('marketplace.public.maker.audience', $currentShop->id) }}">@include('marketplace.partials.maker-glyph',['glyph'=>'audience'])<span>Inbox</span></a>
                    @endif
                </nav>
            @endif
        </section>
    @endif
    @if($organizes)
        <a class="ac-organizer" href="{{ route('marketplace.public.organizer.dashboard') }}">@include('marketplace.partials.maker-glyph',['glyph'=>'markets']) Organizer workspace @include('marketplace.partials.maker-glyph',['glyph'=>'next'])</a>
    @endif
    <div class="ac-groups">
        <section class="ac-group" aria-labelledby="ac-personal">
            <h2 id="ac-personal">Shopping</h2>
            <nav aria-label="Your workspaces">
                <a id="orders" href="{{ route('marketplace.public.account.orders') }}">@include('marketplace.partials.maker-glyph',['glyph'=>'bag']) My purchases</a>
                <a href="{{ route('marketplace.public.pickup.asks') }}">@include('marketplace.partials.maker-glyph',['glyph'=>'pickups']) Pickup requests</a>
                <a href="{{ route('marketplace.public.account.favorites') }}">@include('marketplace.partials.maker-glyph',['glyph'=>'star']) Saved finds &amp; Top 8</a>
                <a href="{{ route('marketplace.public.market-life') }}">@include('marketplace.partials.maker-glyph',['glyph'=>'markets']) My markets</a>
            </nav>
        </section>
        <section class="ac-group" aria-labelledby="ac-social">
            <div class="ac-social-heading">
                <h2 id="ac-social">Community</h2>
                @if(config('marketplace.customer_posts'))
                    <a href="{{ route('marketplace.public.social.me', ['compose'=>1]) }}">@include('marketplace.partials.maker-glyph',['glyph'=>'pen']) Create post</a>
                @endif
            </div>
            <nav aria-label="Your community">
                <a href="{{ route('marketplace.public.account.messages') }}">@include('marketplace.partials.maker-glyph',['glyph'=>'audience']) {{ $shops->isNotEmpty() ? 'Personal inbox' : 'Inbox' }}</a>
                <a href="{{ route('marketplace.public.social.hub') }}">@include('marketplace.partials.maker-glyph',['glyph'=>'customers']) Friends &amp; circles</a>
                <a href="#following">@include('marketplace.partials.maker-glyph',['glyph'=>'pin']) Following @if($followed->total() + count($followedVenues)) ({{ $followed->total() + count($followedVenues) }})@endif</a>
                <a href="#ac-passport">@include('marketplace.partials.maker-glyph',['glyph'=>'stamp']) Market Passport</a>
            </nav>
        </section>
    </div>
    <div class="ac-lower">
        <section class="account-settings" id="settings" aria-labelledby="settings-heading">
            <h2 id="settings-heading">Settings</h2>
            <a href="{{ route('marketplace.public.social.hub') }}#preferences">Customize public profile</a>
            <details id="profile" class="panel account-profile" @if($errors->any() || session('status') === 'Your profile is saved.') open @endif>
                <summary>Edit account details</summary>
                <form action="{{ route('marketplace.public.account.profile') }}" method="post" enctype="multipart/form-data" class="stack" data-profile-form>@csrf
                    <label>Display name<input name="name" autocomplete="nickname" value="{{ old('name', $identity->name) }}" required maxlength="100"></label>
                    <label>Town<input name="town" autocomplete="address-level2" value="{{ old('town', $profile?->town) }}" maxlength="100"></label>
                    <label>About you<textarea name="bio" rows="2" maxlength="320">{{ old('bio', $profile?->bio) }}</textarea></label>
                    <label>Profile photo <small>JPEG, PNG or WebP · Square crop</small><input name="photo" type="file" accept="image/jpeg,image/png,image/webp"></label>
                    <div class="profile-preview" hidden data-preview-container>
                        <img class="customer-avatar" data-photo-preview hidden alt="New profile photo preview">
                        <button type="button" class="text-link" data-cancel-photo>Clear selection</button>
                    </div>
                    @if($profile?->has_photo)<label class="form-choice"><input type="checkbox" name="remove_photo" value="1"><span>Remove current photo</span></label>@endif
                    <div role="status" data-photo-status></div>
                    @if($categories->isNotEmpty())
                        <fieldset class="interest-picker"><legend>What do you love?</legend>
                            <input type="hidden" name="interest_picker" value="1">
                            @foreach($categories as $slug=>$name)
                                <label><input type="checkbox" name="interests[]" value="{{ $slug }}" @checked(in_array($slug, (array)old('interests', old('interest_picker') ? [] : $interests->keys()->all()), true))>{{ $name }}</label>
                            @endforeach
                        </fieldset>
                    @endif
                    <button type="submit" class="button">Save profile</button>
                </form>
            </details>
            @if($memberHome->canSwitch())
                <a class="home-setting" data-home-settings href="{{ route('marketplace.public.account.home') }}" aria-haspopup="dialog">
                    @include('marketplace.partials.maker-glyph', ['glyph' => 'home'])
                    <span>Home on this device<small>{{ $memberHome->needsChoice ? 'Choose where to start' : $memberHome->label }}</small></span>
                    <strong>Change</strong>
                </a>
            @endif
            <a href="{{ route('marketplace.public.account.notifications.preferences') }}">Notification settings</a>
            <a href="{{ route('marketplace.public.plus.preferences') }}">Text alerts, emails &amp; saved markets</a>
            <a href="{{ route('marketplace.public.account.security') }}">Sign-in security</a>
            <form action="{{ route('marketplace.public.account.logout') }}" method="post">@csrf<button class="text-button">Sign out</button></form>
        </section>
        <div class="ac-more">
            <details>
                <summary>Business tools</summary>
                @if($shops->isEmpty())
                    <a href="{{ $makerHome }}">Set up a maker shop</a>
                @elseif($currentShop)
                    @if($currentShop->status === 'approved')<a href="{{ route('marketplace.public.selected-catalog', $currentShop->id) }}">Shopify</a>@endif
                    <a href="{{ route('marketplace.public.maker.stats', $currentShop->id) }}">Shop stats</a>
                @else
                    <a href="{{ $makerHome }}">Switch shops</a>
                @endif
                @unless($organizes)<a href="{{ route('marketplace.public.organizer.setup') }}">Set up a market</a>@endunless
            </details>
            <details>
                <summary>Shopping history</summary>
                <a href="{{ route('marketplace.public.purchases') }}">Makers I’ve bought from</a>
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
            </details>
            <details id="following" @if(request()->has('makers')) open @endif>
                <summary>Following ({{ $followed->total() + count($followedVenues) }})</summary>
                @if($followedVenues)
                    <h2>Markets you follow</h2>
                    <nav aria-label="Markets you follow" class="account-venues">
                        @foreach($followedVenues as $followedVenue)
                            <a href="{{ $followedVenue['url'] }}">{{ $followedVenue['name'] }}</a>
                        @endforeach
                    </nav>
                @endif
                <div class="board-heading"><h2>Your makers</h2><a href="{{ route('marketplace.public.stories', ['feed' => 'following']) }}">Open following feed</a></div>
                @forelse($followed as $maker)<a class="board-maker" href="{{ route('marketplace.public.maker', $maker->slug) }}">@include('marketplace.partials.craft-avatar')<span><strong>{{ $maker->name }}</strong><small>{{ $maker->city }}</small></span></a>
                    <a class="text-link" href="{{ route('marketplace.public.account.maker-messages', $maker->id) }}">Message {{ $maker->name }} or manage follower privacy</a>
                @empty<p>Follow a maker from a post or their shop to see them here.</p><a class="text-link" href="{{ route('marketplace.public.stories') }}#feed">Browse the maker feed</a>@endforelse
                {{ $followed->links('marketplace.partials.pagination') }}
            </details>
            <details id="ac-passport">
                <summary>Market Passport</summary>
                @include('marketplace.partials.market-passport')
            </details>
        </div>
    </div>
    <p class="account-foot">Signed in as {{ $identity->email }}.</p>
</div>
@endif
@endsection
