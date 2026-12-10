@extends('marketplace.layout')
@section('title', 'Become a maker')
@section('content')
<div class="page-shell">
    <section class="creator-intro">
        <div><h1 class="maker-invitation">{{ config('marketplace.maker_invitation') }}</h1>
            <p>Give customers a place to shop your goods and see how you make them. Open to independent makers in Upstate South Carolina.</p>
            <div class="creator-links"><a class="button" href="#creator-start">{{ $identity ? 'Your maker workspace' : 'Become a maker' }}</a><a class="text-link" href="{{ route('marketplace.public.watch') }}">Watch the makers</a></div>
        </div>
        <figure class="seller-photo"><img src="/images/marketplace/modern-forestry/pouring-candles.webp" alt="Sarah Collins pouring a batch of Modern Forestry candles" fetchpriority="high" width="1095" height="1080"><figcaption>Sarah Collins · Modern Forestry</figcaption></figure>
    </section>
    <section class="website-offer" aria-labelledby="everbranch-websites"><h2 id="everbranch-websites">Give your business its own website</h2>
        <p>Explore an Everbranch storefront for your products. Verified Everbranch Retail members pay a 5% marketplace fee on eligible sales. Teams helps you organize the work and Trajectory helps you plan customer follow-up.</p>
        <div class="creator-links"><a class="text-link" href="https://theeverbranch.com/platform/promo">Explore Everbranch websites</a><a class="text-link" href="https://theeverbranch.com/platform/plans">Compare plans</a></div>
    </section>
    <section aria-labelledby="creator-video-title"><h2 id="creator-video-title">Share what you make</h2>
        <div class="creator-formats">
            <a href="{{ route('marketplace.public.watch', ['format' => 'short']) }}"><img src="/images/marketplace/retail.jpg" alt="" loading="lazy"><strong>Watch shorts</strong><span>A quick look at a product, process, or market day.</span></a>
            <a href="{{ route('marketplace.public.watch', ['format' => 'long']) }}"><img src="/images/marketplace/channels/evergrove-software-xwu72m-cover.webp" alt="" loading="lazy"><strong>Explore long videos</strong><span>Walkthroughs, maker stories, and full episodes.</span></a>
        </div>
    </section>
    <div class="narrow" id="creator-start"><h2>Start your maker page</h2>
    <p>Apply with your business name, town, and story. You can add a personal profile later if you’d like shoppers to meet you. Connect your Everbranch website to share a collection and keep your shop updated automatically. Once approved, you can request video access in Maker Studio. Upload a short or a long video and submit it for review.</p>
    <section aria-labelledby="seller-terms">
        <h3 id="seller-terms">Free to list. Fees when you sell.</h3>
        <p>List your goods for $0. Standard marketplace checkout fees are 6.5% of merchandise sales, plus 3% + 25¢ per order for payment processing and 20¢ per unit sold. Verified Everbranch Retail makers qualify for a 5% marketplace fee.</p>
        <p>Shipping and tax are excluded. For sales through your connected Shopify checkout, your store collects payment and pays its own processor. The marketplace commission and sold-item fee still apply. Your accepted agreement governs any negotiated rates.</p>
        <div class="creator-links">
            <a class="text-link" href="{{ route('marketplace.public.fees') }}">See seller fees and calculate earnings</a>
            <a class="text-link" href="{{ route('marketplace.public.advertising') }}">Explore optional advertising</a>
        </div>
    </section>
@if(!$identity)<section class="panel"><h2>Let’s meet.</h2><p>Sign in with your email to apply. You don’t need an Everbranch subscription.</p><a class="button" href="{{ route('marketplace.public.join', ['role' => 'maker']) }}">Start with your email</a></section>@else @foreach($memberships as $membership)<a class="panel order-summary" href="/maker/{{ $membership->maker_id }}"><strong>{{ $membership->maker->name }}</strong><span class="badge">{{ ucfirst($membership->maker->status) }}</span></a>
@if($membership->role === 'owner')<a class="text-link" href="{{ route('marketplace.public.maker.videos', $membership->maker_id) }}">Open Maker Studio for {{ $membership->maker->name }}</a>@endif
@endforeach<section class="panel"><h2>Tell us what you make.</h2><form action="/sell" method="post" class="stack">@csrf<label>Business or maker name<input name="name" value="{{ old('name') }}" required maxlength="160" autocomplete="organization"></label><label>Your Upstate town or city<input name="city" value="{{ old('city') }}" required maxlength="100" placeholder="Easley, Greenville, Spartanburg…"></label><label>The story behind your goods<textarea name="story" required maxlength="5000" placeholder="What do you make, and what makes it yours?">{{ old('story') }}</textarea></label><button class="button">Apply to become a maker</button><p class="fine-print">We review makers and initial listings before they go live. You can prepare products while your application is being reviewed.</p></form></section>@endif</div></div>
@endsection
