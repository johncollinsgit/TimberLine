@extends('marketplace.layout')
@section('title', 'Your review')
@push('head')
    <link rel="stylesheet" href="/images/marketplace/basket/reviews.css">
@endpush
@section('content')
@php
    $review = $entry['review'] ?? null;
    $params = [$order->id, $line->id];
@endphp
<div class="review-page">
    <header>
        <h1>{{ $entry && !$review ? 'Review item' : 'Your review' }}</h1>
        <a class="button secondary" href="{{ route('marketplace.public.account.order', $order->id) }}">View order</a>
    </header>
    <section class="review-sheet">
        <div class="review-item">
            @include('marketplace.partials.sales-image', ['photo' => $order->itemPhoto($line) ?: $line->maker?->avatarUrl()])
            <div><strong>{{ $line->title }}</strong><small>{{ $line->maker?->name }}</small></div>
        </div>
        @if(!$entry)
            <p>This purchase isn’t eligible for a review.</p>
        @elseif(!$review)
            <form method="post" action="{{ route('marketplace.public.reviews.store', $params) }}" class="write-review">
                @csrf
                <fieldset>
                    <legend>How was the item?</legend>
                    <div class="review-stars">
                        @foreach(range(1, 5) as $rating)
                            <label>
                                <input type="radio" name="rating" value="{{ $rating }}" required @checked(old('rating') == $rating)>
                                <span class="sr-only">{{ $rating }} {{ Str::plural('star', $rating) }}</span>
                                @include('marketplace.reviews.star')
                            </label>
                        @endforeach
                    </div>
                </fieldset>
                <label for="review-body">Your review</label>
                <textarea id="review-body" name="body" rows="4" maxlength="1500" required placeholder="What worked? What could be better?">{{ is_string(old('body')) ? old('body') : '' }}</textarea>
                <small>Any rating earns one private stamp on publication. No cash value. Full refunds remove the stamp.</small>
                <label class="review-consent"><input type="checkbox" required name="public_review" value="1">
                    <span>Publish without my name after moderation.</span>
                </label>
                <button class="button">Submit public review</button>
            </form>
            <a class="review-help" href="{{ route('marketplace.public.account.order', $order->id) }}#order-messages">Get private order help</a>
        @else
            <div class="review-state">
                <strong>{{ match($review->status) {
                    'published' => 'Published', 'pending' => 'Awaiting moderation',
                    'hidden' => 'Hidden', default => 'Not published',
                } }}</strong>
                @if($review->reason)<p>{{ \App\Models\Marketplace\ProductReview::REASONS[$review->reason] }}</p>@endif
                @if($entry['stamp'])<small class="review-stamp">Review stamp earned · Private</small>@endif
            </div>
            @include('marketplace.reviews.rating')
            <p class="preserve-lines">{{ $review->body }}</p>
            @if($product)
                <a class="review-help" href="{{ route('marketplace.public.product', $product->slug) }}#product-reviews">See product reviews</a>
            @endif
            <details><summary>Remove review</summary>
                <form method="post" action="{{ route('marketplace.public.reviews.withdraw', $params) }}">
                    @csrf @method('DELETE')
                    <p>This permanently removes your review and stamp. You can’t review this purchase again.</p>
                    <button class="button secondary">Remove permanently</button>
                </form>
            </details>
        @endif
    </section>
</div>
@endsection
