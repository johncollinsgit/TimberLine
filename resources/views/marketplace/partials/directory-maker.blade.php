@inject('profiles', 'App\Services\Marketplace\MakerProfile')
@php
    $bio = $profiles->biography($maker);
    $cover = $profiles->coverImage($maker) ?: ($maker->listings->first()?->images[0] ?? null);
    $following = $followedMakers->has($maker->id);
@endphp
<article class="directory-card" id="maker-{{ $maker->id }}" tabindex="-1">
    @if($cover)
        <div class="directory-art">
            <img src="{{ $cover }}" alt="" loading="{{ $eager ? 'eager' : 'lazy' }}" width="480" height="300">
        </div>
    @endif
    <div class="directory-story">
        <h3>{{ $maker->name }}</h3>
        @if(filled($bio['location'] ?? null))<small>{{ $bio['location'] }}</small>@endif
        @if($practice = ($bio['practice'] ?? $maker->story))<p>{{ Str::limit($practice, 92) }}</p>@endif
    </div>
    <div class="directory-actions">
        <a class="button" href="{{ route('marketplace.public.maker', $maker->slug) }}" aria-label="Visit shop for {{ $maker->name }}">Visit shop</a>
        @if($identity)
            <form method="post" action="{{ route('marketplace.public.maker.follow', $maker->slug) }}">
                @csrf
                <input type="hidden" name="directory[view]" value="{{ $view }}">
                <input type="hidden" name="directory[q]" value="{{ $term }}">
                <input type="hidden" name="directory[page]" value="{{ $makers->currentPage() }}">
                <input type="hidden" name="following" value="{{ $following ? 0 : 1 }}">
                <button class="button secondary" aria-pressed="{{ $following ? 'true' : 'false' }}" aria-label="Follow {{ $maker->name }}">{{ $following ? 'Following' : 'Follow' }}</button>
            </form>
        @else
            <a class="button secondary" href="{{ route('marketplace.public.join', ['maker' => $maker->slug, 'follow' => 1]) }}" aria-label="Follow {{ $maker->name }}">Follow</a>
        @endif
    </div>
</article>
