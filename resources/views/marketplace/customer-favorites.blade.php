@extends('marketplace.layout')
@section('title', 'Your favorites')
@section('content')
<div class="page-shell customer-account favorite-page">
    <a class="back-link" href="{{ route('marketplace.public.account') }}">Your account</a>
    <h1>Your favorites</h1>
    <section aria-labelledby="favorite-makers">
        <div class="board-heading">
            <h2 id="favorite-makers">Your Top 8 makers</h2>
            <a href="{{ route('marketplace.public.makers') }}">Find makers</a>
        </div>
        @if($makers->isEmpty())
            <p>Add makers from their shops, then choose their order here.</p>
        @else
            @include('marketplace.partials.top-eight', ['editable' => true])
        @endif
        @if($shareKey)
            <div class="top-eight-sharing">
                <label for="share-url">Anyone with this link can view your Top 8.</label>
                <input id="share-url" type="url" readonly value="{{ route('marketplace.public.top-eight.shared', $shareKey) }}">
                <div class="inline-actions">
                    <a class="text-link" href="{{ route('marketplace.public.top-eight.shared', $shareKey) }}">View shared list</a>
                    <form method="post" action="{{ route('marketplace.public.account.top-eight.share') }}">
                        @csrf<input type="hidden" name="enabled" value="0"><button class="text-button">Turn off sharing</button>
                    </form>
                </div>
            </div>
        @elseif($makers->isNotEmpty())
            <div class="top-eight-sharing">
                <p>Only you can see your Top 8. Create a link to share your ranked makers.</p>
                <form method="post" action="{{ route('marketplace.public.account.top-eight.share') }}">
                    @csrf<input type="hidden" name="enabled" value="1"><button class="button secondary">Create share link</button>
                </form>
            </div>
        @endif
    </section>
    @foreach(['saved' => $saved, 'liked' => $liked] as $kind => $listings)
        <section aria-labelledby="{{ $kind }}-products">
            <div class="board-heading"><h2 id="{{ $kind }}-products">{{ ucfirst($kind) }} products</h2></div>
            @if($listings->isEmpty() && ($kind !== 'saved' || ($savedReferrals->isEmpty() && $selections->isEmpty() && $taggedProducts->isEmpty())))
                <p>{{ $kind === 'saved' ? 'Save a product from its page to find it here.' : 'Products you like will appear here.' }}</p>
                <a class="text-link" href="{{ route('marketplace.public.shop') }}">Browse the shop</a>
            @else
                <div class="product-grid favorite-products">
                    @foreach($listings as $listing)
                        <div>
                            @include('marketplace.partials.card')
                            <form method="post" action="{{ route('marketplace.public.product.preference', ['slug' => $listing->slug, 'kind' => $kind]) }}">
                                @csrf<input type="hidden" name="from" value="favorites"><input type="hidden" name="selected" value="0">
                                <button class="text-button">{{ $kind === 'saved' ? 'Unsave' : 'Unlike' }}<span class="sr-only"> {{ $listing->title }}</span></button>
                            </form>
                        </div>
                    @endforeach
                    @if($kind === 'saved')
                        @foreach($selections as $selection)
                            <article><a class="button secondary" href="{{ route('marketplace.public.selected-catalog.visit', $selection->id) }}">{{ $selection->title }} · {{ $selection->maker->name }}</a></article>
                        @endforeach
                        {{ $selections->links('marketplace.partials.pagination') }}
                        @foreach($taggedProducts as $tag)
                            <a class="button secondary" href="{{ route('marketplace.public.watch.preview', [$tag->video_id, $tag->id]) }}">{{ $tag->label }}</a>
                        @endforeach
                        {{ $taggedProducts->links('marketplace.partials.pagination') }}
                        @foreach($savedReferrals as $item)
                            @include('marketplace.partials.editorial-shop-card', ['referralSource' => 'favorites'])
                        @endforeach
                    @endif
                </div>
            @endif
            {{ $listings->links('marketplace.partials.pagination') }}
        </section>
    @endforeach
</div>
@endsection
