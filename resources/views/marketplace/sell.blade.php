@extends('marketplace.layout')
@section('title', 'Become a Maker')
@push('head') @vite('resources/js/marketplace-maker-guide.js') @endpush
@section('content')
@php
    $returning = $memberships->isNotEmpty();
    $canConnectShopify = app(\App\Services\Marketplace\EvergroveChannelInstallation::class)->canStartInstall();
    $canConnectSquarespace = app(\App\Services\Marketplace\SquarespaceConnection::class)->ready();
    $quickLink = !empty($shopifyDomain) && !$hasShops && !$preview;
    $first = match (true) {
        !$identity && session('maker_link_sent') => 'sent',
        !$identity && $errors->has('email') => 'email',
        !$identity => 'welcome',
        $previewMissing => 'website',
        $errors->has('store') => $canConnectShopify ? 'shopify' : 'website',
        $errors->hasAny(['website', 'file', 'permission', 'shop_preview']) => 'website',
        $errors->hasAny(['name', 'city', 'story', 'category']) => 'profile',
        $errors->has('maker_promise') => $quickLink ? 'profile' : 'review',
        $preview !== null || $errors->any() => 'profile',
        ! empty($shopifyDomain) => 'profile',
        $returning && request()->query('start') !== 'another' => 'shops',
        default => 'website',
    };
@endphp
@if($quickStart)
    @include('marketplace.partials.maker-quick-start')
@else
<div class="maker-guide" data-maker-guide="{{ $first }}">
    @unless($identity)
        @php
            $marketReturn = \App\Services\Marketplace\MemberSession::marketIntent(['market' => old('market')]);
        @endphp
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
            @if(config('marketplace.maker_provider_signup') && !session('maker_email_recovery'))
                @include('marketplace.partials.maker-login', ['entry' => 'signup', 'context' => $marketReturn ?? []])
            @endif
            <form action="{{ route('marketplace.public.join.submit', 'maker') }}" method="post">
                @csrf
                <input type="hidden" name="entry" value="signup">
                <input type="hidden" name="role" value="maker">
                <input type="hidden" name="maker_guide" value="1">
                @if($marketReturn)<input type="hidden" name="market" value="{{ $marketReturn['market'] }}">@endif
                <input type="hidden" name="quick_maker" value="1">
                <label>Email address<input type="email" name="email" placeholder="you@example.com" autocomplete="email" inputmode="email" autocapitalize="none" spellcheck="false" enterkeyhint="go" value="{{ old('email') }}" required maxlength="254"></label>
                <button class="guide-primary" type="submit">Email me a link</button>

            </form>
            <div class="guide-cost">Already have an account? <a class="account-sign-in" href="{{ route('marketplace.public.account', ['role' => 'maker']) }}">Sign in</a></div>
        </section>
        @if(session('maker_link_sent'))
            <section data-guide-step="sent">
                @php
                    // Fixed inbox destinations only. Never put the address, request URL or sign-in link in an outbound URL.
                    $inbox = session('quick_maker') && !$marketReturn ? match (Str::afterLast((string) old('email'), '@')) {
                        'gmail.com', 'googlemail.com' => ['Gmail', 'https://mail.google.com/mail/'],
                        'outlook.com', 'hotmail.com', 'live.com' => ['Outlook', 'https://outlook.live.com/mail/'],
                        'yahoo.com' => ['Yahoo Mail', 'https://mail.yahoo.com/'],
                        'icloud.com', 'me.com', 'mac.com' => ['iCloud Mail', 'https://www.icloud.com/mail/'],
                        default => null,
                    } : null;
                @endphp
                <h1>Check your email.</h1>
                @if(session('quick_maker'))
                    <p>We sent a sign-in link to <strong class="guide-address">{{ old('email') }}</strong></p>
                    <p>Open it within 15 minutes and choose <strong>Confirm sign-in</strong> to continue to your shop.</p>
                @else
                    <p>Open the link sent to <strong>{{ old('email') }}</strong> within 15 minutes to set your password.</p>
                @endif
                @if($inbox)
                    <a class="guide-primary" href="{{ $inbox[1] }}" target="_blank" rel="noopener noreferrer">
                        @include('marketplace.partials.maker-glyph', ['glyph' => 'email']) Open {{ $inbox[0] }}
                    </a>
                @endif
                @if($marketReturn)
                    <p>Use this browser to return to your market application.</p>
                @else
                    <p class="guide-mail-help">Can’t find it? Check your spam folder.</p>
                @endif
                <form action="{{ route('marketplace.public.join.submit', 'maker') }}" method="post">
                    @csrf
                    @if($marketReturn)<input type="hidden" name="market" value="{{ $marketReturn['market'] }}">@endif
                    <input type="hidden" name="maker_guide" value="1">
                    @if(session('quick_maker'))<input type="hidden" name="quick_maker" value="1">@endif
                    <input type="hidden" name="email" value="{{ old('email') }}">
                    <button class="guide-link" type="submit">Send another link</button>
                </form>
                <a class="guide-link" data-guide-go="email" href="{{ route('marketplace.public.join.path', ['path' => 'maker', ...$marketReturn]) }}">Use a different email</a>
            </section>
        @endif
    @else
        @if($returning)
            <section data-guide-step="shops" @if($first !== 'shops') hidden @endif>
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
                    @error('store')<small role="alert">{{ $message }}</small>@enderror
                    <small>Check that you’re in the right store in Shopify. Then open Markets &amp; Makers and choose <strong>Connect my maker profile</strong>.</small>
                    <button class="guide-primary guide-shopify" type="submit" aria-label="Continue to Shopify">@include('marketplace.partials.shopify-label', ['verb' => 'Continue to'])</button>
                </form>
                <button class="button secondary guide-skip" type="button" data-guide-go="profile" data-connect-shopify data-skip-website>Apply first, then connect</button>
            </section>
        @endif
        <form action="{{ route('marketplace.public.apply') }}" method="post" enctype="multipart/form-data" data-maker-form
            @if(!$returning && !$preview && !$previewMissing && empty($shopifyDomain))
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
                <h1>Bring your shop online</h1>
                <div @class(['guide-sources', 'guide-has-shopify' => $canConnectShopify])>
                    <div class="guide-source">
                        <img src="/images/marketplace/categories/ceramics.jpg" width="640" height="320" alt="">
                        <div>
                            <h2>Import from a website</h2>
                            <p id="website-help">Paste a shop, collection or product link. Choose which photos, prices and options to copy.</p>
                        </div>
                        <label for="shop-page" class="guide-source-url">Shop website</label>
                        @if($previewMissing)
                            <p role="alert">This preview is no longer available. Enter your shop link again.</p>
                        @endif
                        <input id="shop-page" name="website" value="{{ $fields['website'] ?? '' }}" aria-describedby="website-help" inputmode="url" autocomplete="url" autocapitalize="none" maxlength="1800" placeholder="yourshop.com">
                        <button type="submit" class="guide-primary" formaction="{{ route('marketplace.public.sell.website') }}" formnovalidate name="permission" value="1">Fill from my website</button>
                    </div>
                    @if($canConnectShopify)
                        <div class="guide-source">
                            <img src="/images/marketplace/retail.jpg" width="640" height="320" alt="">
                            <div>
                                <h2>Keep inventory in sync</h2>
                                <p id="guide-stock">Choose products from Shopify and keep stock updated as you sell.</p>
                            </div>
                            <button type="button" class="guide-primary guide-shopify" data-guide-go="shopify" data-skip-website data-connect-shopify aria-label="Connect Shopify" aria-describedby="guide-stock">
                                @include('marketplace.partials.shopify-label', ['verb' => 'Connect'])
                            </button>
                        </div>
                    @endif
                </div>
                <button type="button" class="guide-primary guide-website guide-manual" data-guide-go="profile" data-skip-website>
                    @include('marketplace.partials.maker-glyph', ['glyph'=>'pen']) Enter details by hand
                </button>
                @unless($canConnectShopify)
                    <button type="button" class="guide-sync" disabled>
                        <span>Shopify inventory sync</span>
                        <small>Coming soon</small>
                    </button>
                @endunless
                @if($canConnectSquarespace)
                    <button type="button" class="guide-primary guide-website" data-guide-go="profile" data-skip-website data-connect-squarespace>
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M9 15l6-6M13 6l1-1a4.24 4.24 0 0 1 6 6l-3 3a4.24 4.24 0 0 1-6 0M11 18l-1 1a4.24 4.24 0 0 1-6-6l3-3a4.24 4.24 0 0 1 6 0"/></svg>
                        Connect Squarespace
                    </button>
                @endif
                <details class="guide-upload" @if($errors->has('file')) open @endif>
                    <summary>Import a product CSV</summary>
                    <label>Product file (up to 5 MB)<input name="file" type="file" accept=".csv,text/csv"></label>
                    <button type="submit" class="guide-primary" formaction="{{ route('marketplace.public.sell.website') }}" formnovalidate name="permission" value="1" data-guide-csv hidden>Preview products</button>
                </details>
                <small class="guide-copy-note">Only copy products you have permission to use.</small>
            </section>
            <section data-guide-step="profile">
                @include('marketplace.partials.guide-progress', ['number' => 3, 'back' => 'website'])
                <h1>{{ !empty($preview['items']) ? 'Review your shop' : 'Tell us about your work.' }}</h1>
                <p class="guide-connection" data-shopify-next hidden>Shopify selected · {{ $shopifyDomain ?? 'Connect after you submit this page.' }}</p>
                @if($canConnectSquarespace)<p class="guide-connection" data-squarespace-next hidden>Squarespace · Connect after you apply.</p>@endif
                @if($preview)
                    <div data-website-preview>
                        <input type="hidden" name="shop_preview" value="{{ $previewKey }}">
                        @if($preview['profile']['logo'])<img alt="" src="{{ $preview['profile']['logo'] }}" width="42" height="42" referrerpolicy="no-referrer">@endif
                        <small>{{ $preview['profile']['name'] ?: $preview['label'] }} · {{ $preview['platform'] }}
                            @if(count($preview['items'])) · {{ count($preview['items']) }} {{ count($preview['items']) === 1 ? 'product option' : 'product options' }}.@endif
                            @if(($preview['scope'] ?? '') === 'shop' && str_starts_with(parse_url($preview['url'], PHP_URL_PATH) ?? '', '/pages/'))
                                Showing the shop’s public catalog.
                            @endif
                            Private preview for 20 minutes.
                        </small>
                        @if(empty($preview['items']))
                            @if(!empty($preview['partial']))
                                <p>The full catalog was unavailable. Try a product link or upload a CSV.</p>
                            @else
                                <p>We found your shop details, but no products with USD prices. Try a product link{{ $canConnectShopify ? ' or connect Shopify' : '' }}.</p>
                            @endif
                            <button type="button" class="guide-link" data-guide-go="website">Try another import</button>
                        @elseif(!empty($preview['partial']))
                            <p>{{ $preview['scope'] === 'page' ? 'Only the products on this page were available.' : 'This is a partial catalog.' }} Try a smaller collection{{ $canConnectShopify ? ' or connect Shopify' : '' }} for more.</p>
                            <button type="button" class="guide-link" data-guide-go="website">Change import</button>
                        @endif
                    </div>
                @endif
                <div class="guide-profile-fields">
                @include('marketplace.partials.maker-basic-fields')
                </div>
                <details data-import-category @if($quickLink) hidden @endif @if(!empty($fields['category']) || $errors->has('category')) open @endif>
                    <summary>Default product category (optional)</summary>
                    <label>Category for imports without one<input name="category" value="{{ $fields['category'] ?? '' }}" maxlength="80" placeholder="Pottery, jewelry, woodwork…"></label>
                </details>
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
                <div class="guide-next-action">
                    @if(!empty($preview['items']))<span data-selection-count aria-live="polite"></span>@endif
                    <button type="button" class="guide-primary" data-guide-go="review" @if($quickLink) hidden @endif>Review my page</button>
                </div>
                @if(!empty($preview['items']))
                    @include('marketplace.partials.guide-products')
                @endif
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
@endif
@endsection
