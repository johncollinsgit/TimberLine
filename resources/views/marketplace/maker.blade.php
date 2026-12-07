@extends('marketplace.layout')
@section('title', $maker->name)
@section('content')
<div class="page-shell craft-shop"><a class="back-link" href="/makers">← All makers</a>
@if($channelArt)<img class="maker-channel-cover" src="{{ $channelArt }}-cover.webp" alt="" width="1280" height="488">@endif
<div class="maker-intro">
@if($channelArt)<img class="maker-channel-avatar" src="{{ $channelArt }}-avatar.webp" alt="" width="96" height="96">
@elseif($maker->image_url)<img class="maker-channel-avatar" src="{{ $maker->image_url }}" alt="" width="96" height="96">@else<span class="maker-initial large">{{ mb_substr($maker->name,0,1) }}</span>@endif<div>@if(filled($bio['location'] ?? null))<span class="eyebrow">{{ $bio['location'] }}</span>@endif<h1>{{ $maker->name }}</h1><p class="preserve-lines">{{ $maker->story }}</p></div></div>
<div class="shop-tools">
    @if($identity)<form method="post" action="{{ route('marketplace.public.maker.follow', $maker->slug) }}">@csrf<input type="hidden" name="following" value="{{ $isFollowing ? 0 : 1 }}"><button class="button secondary">{{ $isFollowing ? 'Unfollow maker' : 'Follow maker' }}</button></form>
    @else<a class="button secondary" href="{{ route('marketplace.public.account', ['maker' => $maker->slug]) }}">Sign in to follow</a>@endif
    <a class="text-link" href="#maker-goods">Browse products ↓</a>
    <a class="text-link" href="{{ route('marketplace.public.community.index', ['maker' => $maker->slug]) }}">Posts &amp; photos</a>
    @if($identity)
        <form method="post" action="{{ route('marketplace.public.account.top-eight.maker', $maker->slug) }}">
            @csrf<input type="hidden" name="action" value="{{ $inTopEight ? 'remove' : 'add' }}">
            <button class="button secondary">{{ $inTopEight ? 'Remove from Top 8' : 'Add to Top 8' }}</button>
        </form>
        <a class="text-link" href="{{ route('marketplace.public.account.favorites') }}">Your Top 8</a>
    @endif
</div>
@include('marketplace.partials.public-maker-story')
@include('marketplace.videos.live')
<nav class="creator-links" aria-label="{{ $maker->name }} videos">
    <a class="button secondary" href="{{ route('marketplace.public.watch', ['maker' => $maker->slug, 'format' => 'short']) }}">Watch shorts</a>
    <a class="button secondary" href="{{ route('marketplace.public.watch', ['maker' => $maker->slug, 'format' => 'long']) }}">Watch long videos</a>
</nav>
@if($videos->isNotEmpty())
    <section aria-labelledby="maker-videos">
        <div class="heading-row"><h2 id="maker-videos">Latest videos</h2><a class="text-link" href="{{ route('marketplace.public.watch', ['maker' => $maker->slug]) }}">Watch {{ $maker->name }}</a></div>
        <div class="product-grid">
            @foreach($videos as $video)
                <article><a class="maker-channel-video" href="{{ route('marketplace.public.watch.show', $video->id) }}">
                    <img src="{{ route('marketplace.public.watch.poster', $video->id) }}" loading="lazy" alt="">
                    <h3>{{ $video->title }}</h3>@if($video->maker_id !== $maker->id)<small>{{ $video->maker->name }}</small>@endif
                </a></article>
            @endforeach
        </div>
    </section>
@endif
@if($markets->isNotEmpty())
    <section id="maker-appearances"><h2>Meet this maker at a market</h2><ul>
        @foreach($markets as $market)<li><a href="{{ route('marketplace.public.markets', ['maker' => $maker->slug]) }}#market-{{ $market->id }}">{{ $market->name }}</a> · {{ $market->starts_at->timezone($market->timezone)->format('M j, Y') }}</li>@endforeach
    </ul></section>
@endif
<h2 id="maker-goods">Products from {{ $maker->name }}</h2><div class="product-grid">@forelse($listings as $listing)@include('marketplace.partials.card')@empty<p>Fresh goods are on their way. Check back soon.</p>@endforelse</div>{{ $listings->links() }}</div>
@endsection
