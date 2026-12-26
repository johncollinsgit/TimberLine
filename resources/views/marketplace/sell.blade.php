@extends('marketplace.layout')
@section('title', 'Become a Maker')
@push('head') @vite('resources/js/marketplace-maker-guide.js') @endpush
@section('content')
@php
    $returning = $memberships->isNotEmpty();
    $canConnectShopify = app(\App\Services\Marketplace\EvergroveChannelInstallation::class)->enabled();
    $canConnectSquarespace = app(\App\Services\Marketplace\SquarespaceConnection::class)->ready();
    $quickLink = !empty($shopifyDomain) && !$hasShops && !$preview;
    $first = match (true) {
        !$identity && session('maker_link_sent') => 'sent',
        !$identity && $errors->has('email') => 'email',
        !$identity => 'welcome',
        $errors->has('store') => $canConnectShopify ? 'shopify' : 'website',
        $errors->hasAny(['website', 'file', 'permission', 'shop_preview']) => 'website',
        $errors->hasAny(['name', 'city', 'story', 'category']) => 'profile',
        $errors->has('maker_promise') => $quickLink ? 'profile' : 'review',
        $preview !== null || $errors->any() => 'profile',
        ! empty($shopifyDomain) => 'profile',
        $returning => 'shops',
        default => 'website',
    };
@endphp
<div class="maker-guide" data-maker-guide="{{ $first }}">
    @unless($identity)
        @php($marketReturn = \App\Services\Marketplace\MemberSession::marketIntent(['market' => old('market')]))
        <section data-guide-step="welcome" @if($first !== 'welcome') hidden @endif>
            <h1>Sell what you make.</h1>
            <p>Give neighbors a place to shop your work and find you at local markets.</p>
            <a class="guide-primary" data-guide-go="email" href="{{ route('marketplace.public.join.path', 'maker') }}">
                Become a Maker
            </a>
            <div class="guide-cost">Free to list. <a href="{{ route('marketplace.public.fees') }}" data-guide-go="fees">See selling fees</a></div>
            <a class="guide-link" href="{{ route('marketplace.public.demo.soap') }}">Explore a demo shop</a>
            @if($welcome = \App\Services\Marketplace\MakerWelcome::card())
                @include('marketplace.partials.founder-welcome', ['welcome' => $welcome])
            @else
                <a class="guide-watch" href="{{ route('marketplace.public.watch') }}">
                    <svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="1.6" fill="none"/><path d="M10 7.5v9l7-4.5z" fill="currentColor"/></svg>
                    Watch the makers
                </a>
            @endif
        </section>
        <section data-guide-step="email" @if($first !== 'email') hidden @endif>
            @include('marketplace.partials.guide-progress', ['number' => 1, 'back' => 'welcome'])
            <h1>Let’s get you started.</h1>
            <p>We’ll email a link to verify your address. Then you can bring in your shop or start from scratch.</p>
            <form action="{{ route('marketplace.public.join.submit', 'maker') }}" method="post">
                @csrf
                <input type="hidden" name="entry" value="signup">
                <input type="hidden" name="role" value="maker">
                <input type="hidden" name="maker_guide" value="1">
                @if($marketReturn)<input type="hidden" name="market" value="{{ $marketReturn['market'] }}">@endif
                <label>Email address<input type="email" name="email" placeholder="you@example.com" autocomplete="email" value="{{ old('email') }}" required maxlength="254"></label>
                <button class="guide-primary" type="submit">Email me a link</button>
                @if(\App\Services\Marketplace\CommunityLogin::available('google') || \App\Services\Marketplace\CommunityLogin::available('facebook'))
                    @include('marketplace.partials.social-login', ['signup' => true, 'accountForm' => true, 'availableOnly' => true])
                @endif
            </form>
            <div class="guide-cost">Already have an account? <a class="account-sign-in" href="{{ route('marketplace.public.account', ['role' => 'maker']) }}">Sign in</a></div>
        </section>
        @if(session('maker_link_sent'))
            <section data-guide-step="sent">
                <h1>Check your email.</h1>
                <p>Open the link sent to <strong>{{ old('email') }}</strong> within 15 minutes to set your password.</p>
                @if($marketReturn)
                    <p>Use this browser to return to your market application.</p>
                @else
                    <p>Can’t find it? Check your spam folder.</p>
                @endif
                <form action="{{ route('marketplace.public.join.submit', 'maker') }}" method="post">
                    @csrf
                    @if($marketReturn)<input type="hidden" name="market" value="{{ $marketReturn['market'] }}">@endif
                    <input type="hidden" name="maker_guide" value="1">
                    <input type="hidden" name="email" value="{{ old('email') }}">
                    <button class="guide-primary" type="submit">Send another link</button>
                </form>
                <a class="guide-link" data-guide-go="email" href="{{ route('marketplace.public.join.path', ['path' => 'maker', ...$marketReturn]) }}">Use a different email</a>
            </section>
        @endif
    @else
        @if($returning)
            <section data-guide-step="shops">
                <h1>Your maker pages</h1>
                @if($hasShops && $memberships->where('role', 'owner')->count() > 1)
                    <a class="guide-link" href="{{ route('marketplace.public.maker.switch') }}">Switch shops</a>
                @endif
                @foreach($memberships as $membership)
                    <div class="guide-shop">
                        <a href="/maker/{{ $membership->maker_id }}"><strong>{{ $membership->maker->name }}</strong><small>{{ ucfirst($membership->maker->status) }}</small></a>
                        @if($membership->role === 'owner')
                            <a class="guide-link" href="{{ route('marketplace.public.maker.videos', $membership->maker_id) }}">Maker Studio</a>
                            @if(in_array($membership->maker->status, ['pending', 'approved'], true))
                                <a class="guide-link" href="{{ route('marketplace.public.bring', $membership->maker_id) }}">Import products</a>
                            @endif
                        @endif
                    </div>
                @endforeach
                <button type="button" class="guide-primary" data-guide-go="website">Add another maker page</button>
            </section>
        @endif
        @if($canConnectShopify)
            <section data-guide-step="shopify" @if($first !== 'shopify') hidden @endif>
                @include('marketplace.partials.guide-progress', ['number' => 2, 'back' => 'website'])
                <h1>Connect Shopify</h1>
                <form method="post" action="{{ route('marketplace.public.channel.signup') }}">
                    @csrf
                    <label>Shopify store address
                        <input name="store" required maxlength="100" autocapitalize="none" spellcheck="false" placeholder="yourshop.myshopify.com" value="{{ old('store') }}">
                    </label>
                    @error('store')<small role="alert">{{ $message }}</small>@enderror
                    <small>Sign in at Shopify and choose <strong>Connect my maker profile</strong>.</small>
                    <button class="guide-primary" type="submit">Continue to Shopify</button>
                </form>
                <button class="button secondary guide-skip" type="button" data-guide-go="profile" data-connect-shopify data-skip-website>Apply first, then connect</button>
            </section>
        @endif
        <form action="{{ route('marketplace.public.apply') }}" method="post" enctype="multipart/form-data" data-maker-form
            @if(!$returning && !$preview && empty($shopifyDomain))
                data-profile-draft="{{ hash_hmac('sha256', 'maker-application:'.$identity->id, config('app.key')) }}"
            @endif>
            @csrf
            @include('marketplace.applications.onboarding')
            <input type="hidden" name="connect_shopify" value="{{ old('connect_shopify', !empty($shopifyDomain) ? '1' : '0') === '1' ? '1' : '0' }}">
            @if($canConnectSquarespace)
                <input type="hidden" name="connect_squarespace" value="{{ old('connect_squarespace') === '1' ? '1' : '0' }}">
            @endif
            <section data-guide-step="website">
                @include('marketplace.partials.guide-progress', ['number' => 2, 'back' => $returning ? 'shops' : null])
                <h1>Set up your maker page.</h1>
                <button type="button" class="guide-primary" data-guide-go="profile" data-skip-website>Enter details by hand</button>
                @if($canConnectShopify)
                    <button type="button" class="guide-primary guide-shopify" data-guide-go="shopify" data-skip-website data-connect-shopify>
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h16l1 14H3L4 7Z"/><path d="M8 9V6a4 4 0 0 1 8 0v3"/></svg>
                        Connect Shopify
                    </button>
                @endif
                @if($canConnectSquarespace)
                    <button type="button" class="guide-primary guide-website" data-guide-go="profile" data-skip-website data-connect-squarespace>
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M9 15l6-6M13 6l1-1a4.24 4.24 0 0 1 6 6l-3 3a4.24 4.24 0 0 1-6 0M11 18l-1 1a4.24 4.24 0 0 1-6-6l3-3a4.24 4.24 0 0 1 6 0"/></svg>
                        Connect Squarespace
                    </button>
                @endif
                @if(!$canConnectShopify)<small class="guide-sync">Shopify setup is paused. You can connect later.</small>@endif
                <div class="guide-divider">or</div>
                <label>Shop website <small>(optional)</small><input name="website" value="{{ old('website') }}" inputmode="url" autocomplete="url" autocapitalize="none" maxlength="1800" placeholder="yourshop.com"></label>
                <details class="guide-upload" @if($errors->has('file')) open @endif>
                    <summary>Import a product CSV</summary>
                    <label>Product file (up to 5 MB)<input name="file" type="file" accept=".csv,text/csv"></label>
                </details>
                <button type="submit" class="guide-primary guide-website" formaction="{{ route('marketplace.public.sell.website') }}" formnovalidate name="permission" value="1">Fill from my website</button>
                <small>Only copy products you have permission to use.</small>
            </section>
            <section data-guide-step="profile">
                @include('marketplace.partials.guide-progress', ['number' => 3, 'back' => 'website'])
                <h1>Tell us about your work.</h1>
                <p class="guide-connection" data-shopify-next hidden>Shopify selected · {{ $shopifyDomain ?? 'Connect after you submit this page.' }}</p>
                @if($canConnectSquarespace)<p class="guide-connection" data-squarespace-next hidden>Squarespace · Connect after you apply.</p>@endif
                @if($preview)
                    <div data-website-preview>
                        <input type="hidden" name="shop_preview" value="{{ old('shop_preview') }}">
                        @if($preview['profile']['logo'])<img alt="" src="{{ $preview['profile']['logo'] }}" width="42" height="42" referrerpolicy="no-referrer">@endif
                        <small>{{ $preview['profile']['name'] ?: $preview['label'] }} · {{ $preview['platform'] }}
                            @if(count($preview['items'])) · {{ count($preview['items']) }} product options.@endif
                            Private preview for 20 minutes.
                        </small>
                    </div>
                @endif
                <label>Business or maker name<input name="name" value="{{ old('name') }}" required maxlength="160" autocomplete="organization"></label>
                <label>Town or city<input name="city" value="{{ old('city') }}" required maxlength="100" autocomplete="address-level2"></label>
                <label>What do you make?<textarea name="story" required rows="2" maxlength="5000" placeholder="One sentence is enough.">{{ old('story') }}</textarea></label>
                <details data-import-category @if($quickLink) hidden @endif @if(old('category') || $errors->has('category')) open @endif>
                    <summary>Default product category (optional)</summary>
                    <label>Category for imports without one<input name="category" value="{{ old('category') }}" maxlength="80" placeholder="Pottery, jewelry, woodwork…"></label>
                </details>
                @if(!empty($preview['items']))
                    <div data-product-picker>
                        <strong>Choose products</strong><br>
                        <small>Only checked options become private drafts. You can choose later.</small>
                        @if(!empty($preview['skipped']))<small>{{ $preview['skipped'] }} rows skipped. Check visibility, prices and duplicates.</small>@endif
                        <div class="guide-options">
                            @foreach(collect($preview['items'])->groupBy('product') as $options)
                                <details @if($loop->count === 1) open @endif>
                                    <summary>
                                        @if($options->first()['photo'])<img src="{{ $options->first()['photo'] }}" width="44" height="44" loading="lazy" referrerpolicy="no-referrer" alt="">@endif
                                        <span>{{ $options->first()['title'] }} ({{ $options->count() }})</span>
                                    </summary>
                                    @if($options->count() > 1)<button type="button" class="guide-link" data-select-group>Select all options</button>@endif
                                    @foreach($options as $item)
                                        <label>
                                            <input type="checkbox" name="selected[]" value="{{ $item['key'] }}" @checked(in_array($item['key'], (array)old('selected', []), true))>
                                            <span>{{ filled($item['option']) ? $item['option'] : $item['title'] }}@if(($item['reference']['quantity'] ?? null) === 0) · 0 in stock @endif</span>
                                            <b>${{ number_format($item['price']/100,2) }}</b>
                                        </label>
                                    @endforeach
                                </details>
                            @endforeach
                        </div>
                        <small data-selection-count aria-live="polite"></small>
                    </div>
                @endif
                @if($quickLink)
                    <fieldset data-quick-link class="maker-promise">
                        <legend>Connect your shop</legend>
                        @include('marketplace.partials.maker-promise')
                        @include('marketplace.partials.channel-consent', ['domain' => $shopifyDomain])
                        <div class="guide-cost">Free to list. <a href="{{ route('marketplace.public.fees') }}" data-guide-go="fees">See selling fees</a></div>
                        <button class="guide-primary" type="submit" name="submit_link" value="1">Apply and link Shopify</button>
                        <small>Next, choose products privately.</small>
                    </fieldset>
                @endif
                <button type="button" class="guide-primary" data-guide-go="review" @if($quickLink) hidden @endif>Review my page</button>
            </section>
            <section data-guide-step="review">
                @include('marketplace.partials.guide-progress', ['number' => 4, 'back' => 'profile'])
                <h1>Ready to apply?</h1>
                @if($canConnectSquarespace)<p class="guide-connection" data-squarespace-next hidden>Next, sign in to Squarespace and choose products.</p>@endif
                <div class="guide-review" hidden>
                    <strong data-guide-name></strong><span data-guide-city></span>
                    <p data-guide-story></p>
                    <span data-review-count></span>
                </div>
                <div data-review-promise>@unless($quickLink)@include('marketplace.partials.maker-promise')@endunless</div>
                <div class="guide-cost">Free to list. <a href="{{ route('marketplace.public.fees') }}" data-guide-go="fees">See selling fees</a></div>
                <button class="guide-primary" type="submit">Submit application</button>
                <small data-shopify-next hidden>Next, confirm your store and choose products.</small>
                <small>We review your page before it goes live. You can add products right away.</small>
            </section>
        </form>
    @endunless
    <section data-guide-step="fees" hidden>
        <button class="guide-back" type="button" data-guide-go="return">Back</button>
        <h1>Selling fees</h1>
        @include('marketplace.partials.selling-rates')
        <a class="guide-link" href="{{ route('marketplace.public.fees') }}" target="_blank" rel="noopener">Full fee details</a>
    </section>
</div>
@endsection
