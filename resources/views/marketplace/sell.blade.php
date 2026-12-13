@extends('marketplace.layout')
@section('title', 'Start your maker page')
@unless($identity)
    @section('masthead-title', 'sell-title')
    @section('masthead')
        <section class="painted-sell">
            <div class="sell-invitation">
                <h1 id="sell-title" class="maker-invitation">{{ config('marketplace.maker_invitation') }}</h1>
                <p>For independent makers in Upstate South Carolina, Western North Carolina and North Georgia.</p>
                <div class="creator-links">
                    <a class="button" href="{{ route('marketplace.public.join', ['role' => 'maker']) }}">Start a free maker page</a>
                    <a class="text-link" href="{{ route('marketplace.public.account', ['role' => 'maker']) }}">Maker sign in</a>
                </div>
            </div>
        </section>
    @endsection
@endunless
@section('content')
@if(!$identity)
    <div class="page-shell sell-floor">
        <section class="sell-start" id="creator-start">
            <h2>Help neighbors find you again</h2>
            <p>Share your story, show what you make and let customers know where to find you on market day. You can have a page without selling online.</p>
            <p>Free to list. If you decide to sell here, you can pick products from your website or add them by hand.</p>
            <div class="creator-links">
                <a class="text-link" href="{{ route('marketplace.public.demo.soap') }}">Explore a demo soap shop</a>
                <a class="text-link" href="{{ route('marketplace.public.fees') }}">Selling fees</a>
            </div>
        </section>
        <section class="sell-stories" aria-labelledby="creator-video-title">
            <h2 id="creator-video-title">Meet the makers</h2>
            <div class="creator-formats">
                <a href="{{ route('marketplace.public.watch', ['format' => 'short']) }}"><img src="/images/marketplace/retail.jpg" alt="" loading="lazy"><strong>Watch shorts</strong></a>
                <a href="{{ route('marketplace.public.watch', ['format' => 'long']) }}"><img src="/images/marketplace/channels/evergrove-software-xwu72m-cover.webp" alt="" loading="lazy"><strong>Maker stories</strong></a>
            </div>
        </section>
    </div>
@else
    <section class="page-shell maker-intake" id="creator-start" aria-labelledby="maker-page-title">
        @if($hasShops)<a class="text-link" href="{{ route('marketplace.public.maker.switch') }}">My shops</a>@endif
        <h1 id="maker-page-title">{{ $hasShops ? 'Add another maker page' : 'Start your maker page' }}</h1>
        <p>Tell your neighbors what you make and where you’re based. Your page is free. Products are optional.</p>
        <form action="{{ route('marketplace.public.apply') }}" method="post" class="stack" id="maker-intake">@csrf
            {{-- Keep Enter in a profile field from submitting the website preview instead. --}}
            <button type="submit" hidden>Apply to become a maker</button>
            <details class="intake-import" @if(old('website') || $errors->hasAny(['website', 'permission', 'category', 'shop_preview'])) open @endif>
                <summary>Fill from my website <span>(optional)</span></summary>
                <div class="stack">
                    <label>Shop website<input name="website" value="{{ old('website') }}" inputmode="url" autocomplete="url" autocapitalize="none" maxlength="1800" placeholder="yourshop.com"></label>
                    <small>By previewing this website you confirm you manage the shop and can use its content.</small>
                    <button type="submit" class="button secondary" formaction="{{ route('marketplace.public.sell.website') }}" formnovalidate name="permission" value="1">Preview website</button>
                    @if(!empty($preview))
                        <input type="hidden" name="shop_preview" value="{{ old('shop_preview') }}">
                        <div class="notice" role="status">
                            @if($preview['profile']['logo'])<img alt="" src="{{ $preview['profile']['logo'] }}" width="72" height="72" referrerpolicy="no-referrer">@endif
                            <strong>{{ $preview['profile']['name'] ?: $preview['label'] }}</strong> · {{ $preview['platform'] }}
                            <p>Check the suggested details below. Your image and website address stay private.
                            @if(count($preview['items']))You can choose from {{ count($preview['items']) }} product options after you apply. We’ll keep this preview for 20 minutes.
                            @else You can add products later using a link or CSV file.@endif</p>
                        </div>
                    @endif
                    <label>Default product category (optional)<input name="category" value="{{ old('category') }}" maxlength="80" placeholder="Pottery, jewelry, woodwork…"></label>
                    <small>Only for imported products missing a category.</small>
                </div>
            </details>
            <label>Business or maker name<input name="name" value="{{ old('name') }}" required maxlength="160" autocomplete="organization"></label>
            <label>Your town or city<input name="city" value="{{ old('city') }}" required maxlength="100" placeholder="Easley, Greenville, Asheville…" autocomplete="address-level2"></label>
            <label>What do you make?<textarea name="story" required maxlength="5000" placeholder="A sentence about your work is enough.">{{ old('story') }}</textarea></label>
            @include('marketplace.partials.maker-promise')
            <button class="button">Apply to become a maker</button>
            <small>We’ll review your page before it goes live. If you decide to sell online, <a class="text-link" href="{{ route('marketplace.public.fees') }}">see selling fees</a>.</small>
        </form>
    </section>
@endif
@endsection
