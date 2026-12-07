@extends('marketplace.layout')
@section('title', 'Become a maker')
@section('content')
<div class="page-shell">
    <section class="creator-intro">
        <div><h1>Bring your workshop to market.</h1>
            <p>Give customers a place to shop your goods and see how you make them. Open to independent makers in Upstate South Carolina.</p>
            <div class="creator-links"><a class="button" href="#creator-start">{{ $identity ? 'Your maker workspace' : 'Become a maker' }}</a><a class="text-link" href="{{ route('marketplace.public.watch') }}">Watch the makers →</a></div>
        </div>
        <img src="/images/marketplace/pottery-workbench.webp" alt="" fetchpriority="high" width="960" height="640">
    </section>
    <section aria-labelledby="creator-video-title"><h2 id="creator-video-title">Share what you make</h2>
        <div class="creator-formats">
            <a href="{{ route('marketplace.public.watch', ['format' => 'short']) }}"><img src="/images/marketplace/retail.jpg" alt="" loading="lazy"><strong>Watch shorts</strong><span>A quick look at a product, process, or market day.</span></a>
            <a href="{{ route('marketplace.public.watch', ['format' => 'long']) }}"><img src="/images/marketplace/channels/evergrove-software-xwu72m-cover.webp" alt="" loading="lazy"><strong>Explore long videos</strong><span>Walkthroughs, maker stories, and full episodes.</span></a>
        </div>
    </section>
    <div class="narrow" id="creator-start"><h2>Start your maker page</h2>
    <p>Apply with your business name, town, and story. Once approved, you can request video access in Maker Studio. Upload a short or a long video and submit it for review.</p>
<div class="metrics"><div class="metric"><span>Default marketplace fee</span><strong>15%</strong></div><div class="metric"><span>Listing and monthly seller fees</span><strong>$0</strong></div><div class="metric"><span>You keep, before agreed overrides</span><strong>85%</strong></div></div><p class="fine-print">Standard payment processing is included in our share. Shipping collected goes to the maker. Markets and Makers funds its own promotions. Your actual agreement is shown before you accept it.</p>@if(!$identity)<section class="panel"><h2>Let’s meet.</h2><p>Sign in with your email to apply. You don’t need an Everbranch subscription.</p><a class="button" href="/account">Start with your email →</a></section>@else @foreach($memberships as $membership)<a class="panel order-summary" href="/maker/{{ $membership->maker_id }}"><strong>{{ $membership->maker->name }}</strong><span class="badge">{{ ucfirst($membership->maker->status) }} →</span></a>
@if($membership->role === 'owner')<a class="text-link" href="{{ route('marketplace.public.maker.videos', $membership->maker_id) }}">Open Maker Studio for {{ $membership->maker->name }} →</a>@endif
@endforeach<section class="panel"><h2>Tell us what you make.</h2><form action="/sell" method="post" class="stack">@csrf<label>Business or maker name<input name="name" value="{{ old('name') }}" required maxlength="160" autocomplete="organization"></label><label>Your Upstate town or city<input name="city" value="{{ old('city') }}" required maxlength="100" placeholder="Easley, Greenville, Spartanburg…"></label><label>The story behind your goods<textarea name="story" required maxlength="5000" placeholder="What do you make, and what makes it yours?">{{ old('story') }}</textarea></label><button class="button">Apply to become a maker →</button><p class="fine-print">We review makers and initial listings before they go live. You can prepare products while your application is being reviewed.</p></form></section>@endif</div></div>
@endsection
