@extends('marketplace.layout')
@section('title', 'Meet the makers')
@section('content')
<div class="page-shell craft-directory ms-makers">
    <header class="heading-row">
        <h1>Meet the makers</h1>
        <a class="button secondary" href="{{ route('marketplace.public.sell') }}">Open your shop</a>
    </header>
    <form method="get" class="ms-find" role="search" action="{{ route('marketplace.public.makers') }}">
        <input type="search" name="q" value="{{ request('q') }}" aria-label="Maker or city" placeholder="Maker or city" maxlength="100">
        <button class="button">Search</button>
        @if(request()->filled('q'))<a class="text-link" href="{{ route('marketplace.public.makers') }}">Clear</a>@endif
    </form>
    <h2 class="sr-only">Maker profiles</h2>
    <div class="directory-cards">
        @forelse($makers as $maker)
            @php
                $bio = app(\App\Services\Marketplace\MakerProfile::class)->biography($maker);
                $url = route('marketplace.public.maker', $maker->slug);
                $cover = app(\App\Services\Marketplace\MakerProfile::class)->coverImage($maker);
            @endphp
            <article class="directory-card">
                <a href="{{ $url }}" class="directory-art" aria-label="Meet {{ $maker->name }}">
                    @if($cover)<img src="{{ $cover }}" alt="" loading="{{ $loop->first ? 'eager' : 'lazy' }}">@else @include('marketplace.partials.craft-avatar') @endif
                </a>
                <div class="directory-story">
                    <h2><a href="{{ $url }}">{{ $maker->name }}</a></h2>
                    @if(filled($bio['location'] ?? null))<small>{{ $bio['location'] }}</small>@endif
                    @if($practice = ($bio['practice'] ?? $maker->story))<p>{{ Str::limit($practice, 92) }}</p>@endif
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
            <p>No makers found. Try a different name or city.</p>
        @endforelse
    </div>
    {{ $makers->links('marketplace.partials.pagination') }}
</div>
@endsection
