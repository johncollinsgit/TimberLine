@extends('marketplace.layout')
@section('title', 'Your favorites')
@section('content')
<div class="page-shell customer-account favorite-page saved-finds">
    <div class="finds-heading">
        <h1>Your favorites</h1>
        <a class="button secondary" href="{{ route('marketplace.public.account') }}">Account</a>
    </div>
    <nav aria-label="Favorites" class="finds-tabs">
        @foreach(['saved' => ['Saved', $savedCount], 'liked' => ['Liked', $liked->total()], 'makers' => ['Top 8', $makers->count()]] as $tab => [$label, $count])
            <a href="{{ route('marketplace.public.account.favorites', ['view' => $tab]) }}" @if($view === $tab) aria-current="page" @endif>
                {{ $label }} <span>{{ $count }}</span>
            </a>
        @endforeach
    </nav>
    @if($adding)
        @include('marketplace.partials.top-eight-picker')
    @elseif($view === 'makers')
        <section aria-labelledby="favorite-makers">
            <div class="finds-heading">
                <h2 id="favorite-makers">Your Top 8 makers</h2>
                @if($canAdd)
                    <a class="button" href="{{ route('marketplace.public.account.favorites', ['view' => 'makers', 'add' => 1]) }}">Add makers</a>
                @endif
            </div>
            @if($basketPreview ?? false)
                <div class="finds-heading">
                    <span>{{ $profileTopEight ? 'Shown on your public profile' : 'Hidden from your profile' }}</span>
                    <a class="button secondary" href="{{ route('marketplace.public.social.hub') }}#preferences">Profile settings</a>
                </div>
            @elseif($makers->isEmpty())
                <p>Your list starts private.</p>
            @endif
            @if($shareKey)
                <div class="top-eight-sharing">
                    @if($makers->isNotEmpty())
                        <strong>Link sharing is on</strong>
                        <p>Anyone with the link sees your current list.</p>
                        <div data-share-post class="finds-share">
                            <input id="share-url" aria-label="Top 8 link" type="url" readonly value="{{ route('marketplace.public.top-eight.shared', $shareKey) }}">
                            <button class="button" type="button" hidden data-title="My Top 8 makers">Share link</button>
                            <small role="status"></small>
                        </div>
                    @else
                        <p>Your link will work again when a maker is available.</p>
                    @endif
                    <div class="finds-actions">
                        @if($makers->isNotEmpty())
                            <a class="button secondary" href="{{ route('marketplace.public.top-eight.shared', $shareKey) }}">View shared list</a>
                        @endif
                        <form method="post" action="{{ route('marketplace.public.account.top-eight.share') }}">
                            @csrf<input type="hidden" name="view" value="makers"><input type="hidden" name="enabled" value="0">
                            <button class="button secondary">{{ $profileTopEight ? 'Disable link' : 'Turn off sharing' }}</button>
                        </form>
                    </div>
                </div>
            @elseif($makers->isNotEmpty())
                <div class="top-eight-sharing">
                    @unless($profileTopEight)<strong>Private list</strong>@endunless
                    <p>A share link can notify makers. Saved and liked products stay private.</p>
                    <form method="post" action="{{ route('marketplace.public.account.top-eight.share') }}">
                        @csrf<input type="hidden" name="view" value="makers"><input type="hidden" name="enabled" value="1">
                        <button class="button secondary">Create share link</button>
                    </form>
                </div>
            @endif
            @if($makers->isNotEmpty())
                @include('marketplace.partials.top-eight', ['editable' => true])
            @endif
        </section>
    @else
        @php
            $kind = $view;
            $listings = $kind === 'saved' ? $saved : $liked;
        @endphp
        <section aria-labelledby="{{ $kind }}-products">
            <div class="finds-heading">
                <h2 id="{{ $kind }}-products">{{ ucfirst($kind) }} products</h2>
                <span>Private</span>
            </div>
            @if($listings->isEmpty() && ($kind !== 'saved' || $savedCount === 0))
                <p>{{ $kind === 'saved' ? 'Save a product to find it here.' : 'Products you like will appear here.' }}</p>
                <a class="button" href="{{ route('marketplace.public.shop') }}">Browse the shop</a>
            @elseif($listings->isNotEmpty() || ($kind === 'saved' && ($savedReferrals->isNotEmpty() || $selections->isNotEmpty() || $taggedProducts->isNotEmpty())))
                <div class="product-grid favorite-products">
                    @foreach($listings as $listing)
                        @php
                            $option = trim((string) $listing->variant_label);
                            $cardTitle = $option !== '' && $option !== 'Default Title'
                                ? $listing->title.' · '.$option : $listing->title;
                        @endphp
                        <div>
                            @include('marketplace.partials.card', ['cardTitle' => $cardTitle])
                            <form method="post" action="{{ $kind === 'saved'
                                ? route('marketplace.public.account.favorites.remove', ['saved', $listing->id])
                                : route('marketplace.public.product.preference', ['slug' => $listing->slug, 'kind' => $kind]) }}">
                                @csrf
                                @if($kind === 'saved')
                                    @method('DELETE')
                                @else
                                    <input type="hidden" name="from" value="favorites"><input type="hidden" name="view" value="{{ $kind }}"><input type="hidden" name="selected" value="0">
                                @endif
                                <button class="text-button">{{ $kind === 'saved' ? 'Unsave' : 'Unlike' }}<span class="sr-only"> {{ $cardTitle }}</span></button>
                            </form>
                        </div>
                    @endforeach
                    @if($kind === 'saved')
                        @foreach($selections as $selection)
                            @php
                                $option = $selection->snapshot;
                                $label = $selection->title;
                                if (filled($option['option'] ?? null) && $option['option'] !== 'Default Title') {
                                    $label .= ' · '.$option['option'];
                                }
                                $available = !empty($option['available']);
                            @endphp
                            <div>
                                <article class="shop-maker-card">
                                    @include('marketplace.partials.shop-product-tile', [
                                        'tile'=>['title'=>$label, 'photo'=>$option['photo'] ?? null, 'price'=>$option['price_cents'] ?? null,
                                            'url'=>$available ? route('marketplace.public.selected-catalog.visit', $selection->id) : null],
                                        'slug'=>$selection->maker->slug, 'name'=>$selection->maker->name, 'avatar'=>$selection->maker->avatarUrl(),
                                    ])
                                    @unless($available)<small>Sold out</small>@endunless
                                </article>
                                <form method="post" action="{{ route('marketplace.public.account.favorites.remove', ['selection', $selection->id]) }}">
                                    @csrf @method('DELETE')
                                    <button class="text-button">Unsave<span class="sr-only"> {{ $label }}</span></button>
                                </form>
                            </div>
                        @endforeach
                        {{ $selections->links('marketplace.partials.pagination') }}
                        @foreach($taggedProducts as $tag)
                            <div class="saved-video-product">
                                <a class="button secondary" href="{{ route('marketplace.public.watch.preview', [$tag->video_id, $tag->id]) }}">{{ $tag->label }}</a>
                                <form method="post" action="{{ route('marketplace.public.account.favorites.remove', ['video_tag', $tag->id]) }}">
                                    @csrf @method('DELETE')
                                    <button class="text-button">Unsave<span class="sr-only"> {{ $tag->label }}</span></button>
                                </form>
                            </div>
                        @endforeach
                        {{ $taggedProducts->links('marketplace.partials.pagination') }}
                        @foreach($savedReferrals as $item)
                            @include('marketplace.partials.editorial-shop-card', ['referralSource' => 'favorites'])
                        @endforeach
                    @endif
                </div>
            @endif
            {{ $listings->links('marketplace.partials.pagination') }}
            @if($kind === 'saved' && $unavailable->total())
                <section class="unavailable-saves" aria-labelledby="unavailable-saves">
                    <h3 id="unavailable-saves">Unavailable saves</h3>
                    @foreach($unavailable as $item)
                        <div>
                            <span>{{ match ($item->kind) {
                                'selection' => 'Store option',
                                'video_tag' => 'Product from a video',
                                default => 'Product',
                            } }}</span>
                            <form method="post" action="{{ route('marketplace.public.account.favorites.remove', [$item->kind, $item->listing_id]) }}">
                                @csrf @method('DELETE')
                                <button class="text-button">Unsave</button>
                            </form>
                        </div>
                    @endforeach
                    {{ $unavailable->links('marketplace.partials.pagination') }}
                </section>
            @endif
        </section>
    @endif
</div>
@endsection
@if($view !== 'makers' && !request()->has('view'))
    @push('scripts')
        <script>
            if (location.hash === '#favorite-makers') location.replace(@js(route('marketplace.public.account.favorites', ['view' => 'makers'])));
        </script>
    @endpush
@endif
