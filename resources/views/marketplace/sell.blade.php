@extends('marketplace.layout')
@section('title', 'Become a Maker')
@push('head') @vite('resources/js/marketplace-maker-guide.js') @endpush
@section('content')
@php
    $returning = $memberships->isNotEmpty();
    $first = match (true) {
        !$identity && session('maker_link_sent') => 'sent',
        !$identity && $errors->has('email') => 'email',
        !$identity => 'welcome',
        $errors->hasAny(['website', 'file', 'permission', 'shop_preview']) => 'website',
        $errors->hasAny(['name', 'city', 'story', 'category']) => 'profile',
        $errors->has('maker_promise') => 'review',
        $preview !== null || $errors->any() => 'profile',
        $returning => 'shops',
        default => 'website',
    };
@endphp
<div class="maker-guide" data-maker-guide="{{ $first }}">
    @unless($identity)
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
                <p>Open the link we sent to <strong>{{ old('email') }}</strong> within 15 minutes. Choose a password, then we’ll help you set up your shop.</p>
                <a class="guide-link" data-guide-go="email" href="{{ route('marketplace.public.join.path', 'maker') }}">Change email or send again</a>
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
        <form action="{{ route('marketplace.public.apply') }}" method="post" enctype="multipart/form-data" data-maker-form>
            @csrf
            <section data-guide-step="website">
                @include('marketplace.partials.guide-progress', ['number' => 2, 'back' => $returning ? 'shops' : null])
                <h1>Have a shop online?</h1>
                <p>Use your shop link or a product export. You choose what comes over.</p>
                <label>Shop website <small>(optional)</small><input name="website" value="{{ old('website') }}" inputmode="url" autocomplete="url" autocapitalize="none" maxlength="1800" placeholder="yourshop.com"></label>
                <details class="guide-upload" @if($errors->has('file')) open @endif>
                    <summary>Use a Shopify or other product CSV</summary>
                    <label>Product file (up to 5 MB)<input name="file" type="file" accept=".csv,text/csv"></label>
                </details>
                <button type="submit" class="guide-primary" formaction="{{ route('marketplace.public.sell.website') }}" formnovalidate name="permission" value="1">Fill from my website</button>
                <small>Use only a shop or file you have permission to copy.</small>
                <button type="button" class="button secondary" data-guide-go="profile" data-skip-website>Enter details by hand</button>
            </section>
            <section data-guide-step="profile">
                @include('marketplace.partials.guide-progress', ['number' => 3, 'back' => 'website'])
                <h1>Tell us about your work.</h1>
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
                <details @if(old('category') || $errors->has('category')) open @endif>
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
                <button type="button" class="guide-primary" data-guide-go="review">Review my page</button>
            </section>
            <section data-guide-step="review">
                @include('marketplace.partials.guide-progress', ['number' => 4, 'back' => 'profile'])
                <h1>Ready to apply?</h1>
                <div class="guide-review" hidden>
                    <strong data-guide-name></strong><span data-guide-city></span>
                    <p data-guide-story></p>
                    <span data-review-count></span>
                </div>
                @include('marketplace.partials.maker-promise')
                <div class="guide-cost">Free to list. <a href="{{ route('marketplace.public.fees') }}" data-guide-go="fees">See selling fees</a></div>
                <button class="guide-primary" type="submit">Submit application</button>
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
