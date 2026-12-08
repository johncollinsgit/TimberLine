@extends('marketplace.layout')
@section('title', 'Meet the makers')
@section('content')
<div class="page-shell craft-directory">
    <header class="heading-row">
        <h1>Meet the makers</h1>
        <a class="button secondary" href="{{ route('marketplace.public.sell') }}">Open your shop</a>
    </header>
    <h2 class="sr-only">Maker profiles</h2>
    <div class="directory-cards">
        @forelse($makers as $maker)
            @php
                $bio = app(\App\Services\Marketplace\MakerProfile::class)->biography($maker);
                $url = route('marketplace.public.maker', $maker->slug);
                $art = $maker->channelArt();
                $cover = $art ? $art.'-cover.webp' : $maker->image_url;
            @endphp
            <article class="directory-card">
                <a href="{{ $url }}" class="directory-art" aria-label="Meet {{ $maker->name }}">
                    @if($cover)<img src="{{ $cover }}" alt="" loading="{{ $loop->first ? 'eager' : 'lazy' }}">@else @include('marketplace.partials.craft-avatar') @endif
                </a>
                <div class="directory-story">
                    <h2><a href="{{ $url }}">{{ $maker->name }}</a></h2>
                    @if(filled($bio['location'] ?? null))<small>{{ $bio['location'] }}</small>@endif
                    @if($practice = ($bio['practice'] ?? $maker->story))<p>{{ Str::limit($practice, 150) }}</p>@endif
                </div>
                <div class="directory-actions">
                    @if($identity)
                        <form method="post" action="{{ route('marketplace.public.maker.follow', $maker->slug) }}">@csrf
                            <input type="hidden" name="following" value="{{ $followedMakers->has($maker->id) ? 0 : 1 }}">
                            <button class="follow-action" aria-pressed="{{ $followedMakers->has($maker->id) ? 'true' : 'false' }}">{{ $followedMakers->has($maker->id) ? 'Following' : '+ Follow' }}</button>
                        </form>
                    @else<a class="follow-action" href="{{ route('marketplace.public.join', ['maker' => $maker->slug, 'follow' => 1]) }}">+ Follow</a>@endif
                    <a class="text-link" href="{{ $url }}">Meet the maker</a>
                </div>
            </article>
        @empty
            <a class="button" href="{{ route('marketplace.public.sell') }}">Start a maker page</a>
        @endforelse
    </div>
    {{ $makers->links('marketplace.partials.pagination') }}
</div>
@endsection
