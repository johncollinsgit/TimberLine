@extends('marketplace.layout')
@section('title', 'Become a maker')
@section('masthead-title', 'sell-title')
@section('masthead')
<section class="painted-sell">
    <div class="sell-invitation">
        <h1 id="sell-title" class="maker-invitation">{{ config('marketplace.maker_invitation') }}</h1>
            <p>Give customers a place to shop your goods and see how you make them. Open to independent makers in Upstate South Carolina, Western North Carolina and North Georgia.</p>
            <div class="creator-links"><a class="button" href="#creator-start">{{ $identity ? 'Your maker workspace' : 'Become a maker' }}</a><a class="text-link" href="{{ route('marketplace.public.watch') }}">Watch the makers</a></div>
    </div>
</section>
@endsection
@section('content')
<div class="page-shell sell-floor"><div class="sell-stories">
    @include('marketplace.partials.everbranch-deal')
    <p><a class="text-link" href="https://theeverbranch.com/platform/promo">See how an Everbranch storefront works</a></p>
    <section aria-labelledby="creator-video-title"><h2 id="creator-video-title">Share what you make</h2>
        <div class="creator-formats">
            <a href="{{ route('marketplace.public.watch', ['format' => 'short']) }}"><img src="/images/marketplace/retail.jpg" alt="" loading="lazy"><strong>Watch shorts</strong><span>A quick look at a product, process, or market day.</span></a>
            <a href="{{ route('marketplace.public.watch', ['format' => 'long']) }}"><img src="/images/marketplace/channels/evergrove-software-xwu72m-cover.webp" alt="" loading="lazy"><strong>Explore long videos</strong><span>Walkthroughs, maker stories, and full episodes.</span></a>
        </div>
    </section>
    </div>
    <div class="sell-start" id="creator-start"><h2>Start your maker page</h2>
    <p>Tell us what you make and where you work. Already selling online? Add your shop address and choose products by photo while we review your page. You can come back to finish anytime.</p>
    <section aria-labelledby="seller-terms">
        <h3 id="seller-terms">Free to list. Fees when you sell.</h3>
        <p>List your goods for $0. Standard marketplace checkout fees are 6.5% of merchandise sales, plus 3% + 25¢ per order for payment processing and 20¢ per unit sold. Verified Everbranch Retail makers qualify for a 5% marketplace fee.</p>
        <p>Shipping and tax are excluded. For sales through your connected Shopify checkout, your store collects payment and pays its own processor. The marketplace commission and sold-item fee still apply. Your accepted agreement governs any negotiated rates.</p>
        <div class="creator-links">
            <a class="text-link" href="{{ route('marketplace.public.fees') }}">See seller fees and calculate earnings</a>
            <a class="text-link" href="{{ route('marketplace.public.advertising') }}">Promote your shop</a>
        </div>
    </section>
@if(!$identity)<section class="panel"><h2>Let’s meet.</h2><p>Sign in with your email to apply. You don’t need an Everbranch subscription.</p><a class="button" href="{{ route('marketplace.public.join', ['role' => 'maker']) }}">Start with your email</a></section>@else @foreach($memberships as $membership)<a class="panel order-summary" href="/maker/{{ $membership->maker_id }}"><strong>{{ $membership->maker->name }}</strong><span class="badge">{{ ucfirst($membership->maker->status) }}</span></a>
@if($membership->role === 'owner')<a class="text-link" href="{{ route('marketplace.public.maker.videos', $membership->maker_id) }}">Open Maker Studio for {{ $membership->maker->name }}</a>@endif
@if($membership->role === 'owner' && in_array($membership->maker->status,['pending','approved'],true))
    <a class="text-link" href="{{ route('marketplace.public.bring', $membership->maker_id) }}">Bring your shop to {{ $membership->maker->name }}</a>
@endif
@endforeach
<section class="panel" id="maker-intake"><h2>Tell us what you make.</h2>
    <form action="/sell" method="post" class="stack">@csrf
        <label>Shop website (optional)<input name="website" value="{{ old('website') }}" inputmode="url" autocomplete="url" autocapitalize="none" maxlength="1800" placeholder="yourshop.com"></label>
        <small>Start with a homepage or collection link. By previewing this page you confirm you manage the shop and can use its content.</small>
        <button type="submit" class="button secondary" formaction="{{ route('marketplace.public.sell.website') }}" formnovalidate name="permission" value="1">Fill from my website</button>
        @if(!empty($preview))
            <input type="hidden" name="shop_preview" value="{{ old('shop_preview') }}">
            <div class="notice" role="status">
                @if($preview['profile']['logo'])<img alt="" src="{{ $preview['profile']['logo'] }}" width="72" height="72" referrerpolicy="no-referrer" style="border-radius:8px;object-fit:contain;margin-bottom:.6rem">@endif
                <strong>{{ $preview['profile']['name'] ?: $preview['label'] }}</strong> · {{ $preview['platform'] }}
                <p>Check the suggested details below. Your image and website address stay private.
                @if(count($preview['items']))You can choose from {{ count($preview['items']) }} product options after you apply. We’ll keep this preview for 20 minutes.
                @else Add products after you apply using a product link or a CSV file.@endif</p>
            </div>
        @endif
        <label>Business or maker name<input name="name" value="{{ old('name') }}" required maxlength="160" autocomplete="organization"></label>
        <label>Your town or city<input name="city" value="{{ old('city') }}" required maxlength="100" placeholder="Easley, Greenville, Asheville…" autocomplete="address-level2"></label>
        <label>The story behind your goods<textarea name="story" required maxlength="5000" placeholder="A sentence about your work is enough.">{{ old('story') }}</textarea></label>
        <label>Default product category (optional)<input name="category" value="{{ old('category') }}" maxlength="80" placeholder="Pottery, jewelry, woodwork…"></label>
        <small>We’ll use this only for website and CSV products missing a category. You decide what to bring.</small>
        @include('marketplace.partials.maker-promise')
        <button class="button">Apply to become a maker</button>
        <p class="fine-print">We review makers and initial listings before they go live. You can prepare products while your application is being reviewed.</p>
    </form>
</section>@endif</div></div>
@endsection
