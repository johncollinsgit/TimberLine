@inject('profiles', 'App\Services\Marketplace\MakerProfile')
@php
    $bio = $profiles->biography($maker);
    $cover = $profiles->shopBanner(
        $maker,
        (bool) \App\Services\Marketplace\MakerFeatures::visible($maker, $identity),
        app(\App\Services\Marketplace\EditorialShopCatalog::class)->reviewedFor($maker)->first()['photo_url'] ?? $maker->listings->first()?->images[0] ?? null,
    );
    $following = $followedMakers->has($maker->id);
    $shop = route('marketplace.public.maker', $maker->slug);
@endphp
<article class="directory-card" id="maker-{{ $maker->id }}" tabindex="-1">
    <a @class(['directory-art', 'directory-portrait' => ! $cover]) href="{{ $shop }}" aria-label="Meet {{ $maker->name }}">
        @if($cover)
            <img src="{{ $cover }}" style="object-position:{{ (int) ($maker->private_details['public_profile']['banner']['focus'] ?? config('marketplace-makers.'.$maker->slug.'.window.focus', 50)) }}% {{ (int) ($maker->private_details['public_profile']['banner']['height'] ?? 50) }}%" alt="" loading="{{ $eager ? 'eager' : 'lazy' }}" width="640" height="320">
        @else
            @include('marketplace.partials.craft-avatar')
        @endif
    </a>
    <div class="directory-story">
        <h3>{{ $maker->name }}</h3>
        @if(filled($bio['location'] ?? null))<small>{{ $bio['location'] }}</small>@endif
        <p>{{ $profiles->directoryIntro($maker) }}</p>
    </div>
    <div class="directory-actions">
        <a class="button" href="{{ $shop }}" aria-label="Visit shop for {{ $maker->name }}">Visit shop</a>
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
