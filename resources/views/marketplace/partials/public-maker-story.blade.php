@php
    $photos = app(\App\Services\Marketplace\MakerProfile::class)->photos($maker);
    $picturedProducts = $listings->getCollection()->filter(fn ($item) => !empty($item->images[0]))->take(6);
    $source = config('marketplace-makers.'.$maker->slug.'.source');
@endphp
<nav class="profile-sections" aria-label="On this maker page">
    <a href="#maker-story">About</a>
    <a href="{{ route('marketplace.public.community.index', ['maker' => $maker->slug]) }}">Posts</a>
    @if($businesses->isNotEmpty())<a href="#maker-businesses">Businesses</a>@endif
    @if($photos || $picturedProducts->isNotEmpty())<a href="#maker-photos">Photos</a>@endif
    @if($videos->isNotEmpty())<a href="#maker-videos">Videos</a>@endif
    <a href="#maker-goods">Products</a>
    @if($markets->isNotEmpty())<a href="#maker-appearances">Markets</a>@endif
</nav>
@if(collect($bio)->filter()->isNotEmpty())
<section class="profile-story" id="maker-story"><h2>Meet {{ $maker->name }}</h2>
    <dl>@foreach(\App\Services\Marketplace\MakerProfile::FIELDS as $field => $label)
        @if(filled($bio[$field] ?? null))<div><dt>{{ $label }}</dt><dd>{{ $bio[$field] }}</dd></div>@endif
    @endforeach</dl>
    @if($source)<a class="text-link" href="{{ $source['url'] }}">{{ $source['label'] }} ↗</a>@endif
</section>
@endif
@if($businesses->isNotEmpty())
<section id="maker-businesses"><h2>Businesses &amp; projects</h2><div class="profile-businesses">
    @foreach($businesses as $business)
        <a href="{{ route('marketplace.public.maker', $business->slug) }}">
            @include('marketplace.partials.craft-avatar', ['maker' => $business])
            <span><strong>{{ $business->name }}</strong>@if($business->city)<small>{{ $business->city }}</small>@endif</span>
        </a>
    @endforeach
</div></section>
@endif
@if($photos || $picturedProducts->isNotEmpty())
<section id="maker-photos"><h2>Photos</h2><div class="profile-gallery">
    @foreach($photos as $id => $caption)
        <figure><a href="{{ route('marketplace.public.maker.photo', [$maker->slug, $id]) }}"><img src="{{ route('marketplace.public.maker.photo', [$maker->slug, $id]) }}" loading="lazy" alt="{{ $caption }}"></a><figcaption>{{ $caption }}</figcaption></figure>
    @endforeach
    @foreach($picturedProducts as $product)
        <figure><a href="{{ route('marketplace.public.product', $product->slug) }}"><img src="{{ $product->images[0] }}" loading="lazy" alt="{{ $product->title }}"><span>{{ $product->title }}</span></a></figure>
    @endforeach
</div></section>
@endif
