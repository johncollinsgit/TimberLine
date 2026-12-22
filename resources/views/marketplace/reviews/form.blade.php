@extends('marketplace.layout')
@section('title', 'Your review')
@push('head')
    <link rel="stylesheet" href="/images/marketplace/basket/reviews.css">
    @vite('resources/js/marketplace-review-draft.js')
@endpush
@section('content')
@php
    $review = $entry['review'] ?? null;
    $params = [$order->id, $line->id];
@endphp
<div class="review-page">
    <header>
        <h1>{{ $correcting ? 'Edit review' : ($entry && !$review ? 'Review item' : 'Your review') }}</h1>
        <a class="button secondary" href="{{ route('marketplace.public.account.order', $order->id) }}">View order</a>
    </header>
    <section class="review-sheet" data-review-draft="{{ $draftKey }}" data-review-revision="{{ $revision }}">
        <div class="review-item">
            @include('marketplace.partials.sales-image', ['photo' => $order->itemPhoto($line) ?: $line->maker?->avatarUrl()])
            <div><strong>{{ $line->title }}</strong><small>{{ $line->maker?->name }}</small></div>
        </div>
        @if(!$entry)
            <p>{{ $line->refunded_quantity >= $line->quantity ? 'This item was fully refunded.' : 'This purchase isn’t eligible for a review.' }}</p>
        @elseif(!$review || $correcting)
            @if($correcting && $review->reason)
                <div class="review-state"><strong>Reason for moderation</strong><p>{{ \App\Models\Marketplace\ProductReview::REASONS[$review->reason] }}</p></div>
            @endif
            <form method="post" action="{{ route('marketplace.public.reviews.store', $params) }}" class="write-review" @if($restoreDraft) data-review-retry @endif>
                @csrf
                @if($correcting)<input type="hidden" name="revision" value="{{ $revision }}">@endif
                <p class="review-draft-note" data-review-restored role="status" hidden>Draft restored. Confirm before posting.</p>
                <fieldset>
                    <legend>How was the item?</legend>
                    <div class="review-stars">
                        @foreach(range(1, 5) as $rating)
                            <label>
                                <input type="radio" name="rating" value="{{ $rating }}" required @checked(($restoreDraft ? old('rating') : $review?->rating) == $rating)>
                                <span class="sr-only">{{ $rating }} {{ Str::plural('star', $rating) }}</span>
                                @include('marketplace.reviews.star')
                            </label>
                        @endforeach
                    </div>
                </fieldset>
                <label for="review-body">Your review</label>
                <textarea id="review-body" name="body" rows="4" maxlength="1500" required placeholder="What worked? What could be better?">{{ $restoreDraft && is_string(old('body')) ? old('body') : $review?->body }}</textarea>
                <small>Any rating earns one private stamp on publication. No cash value. Full refunds remove the stamp.</small>
                <label class="review-consent"><input type="checkbox" required name="public_review" value="1">
                    <span>Publish without my name after moderation.</span>
                </label>
                <button class="button">{{ $correcting ? 'Resubmit review' : 'Submit public review' }}</button>
                @if($correcting)<a class="button secondary" href="{{ route('marketplace.public.reviews.show', $params) }}">Back to review</a>@endif
            </form>
        @else
            <div class="review-state">
                <strong>{{ match($review->status) {
                    'published' => 'Published', 'pending' => 'Awaiting moderation',
                    'hidden' => 'Hidden', default => 'Not published',
                } }}</strong>
                @if($review->reason)<p>{{ \App\Models\Marketplace\ProductReview::REASONS[$review->reason] }}</p>@endif
                @if($entry['stamp'])
                    <small class="review-stamp">Review stamp earned · Private</small>
                @elseif($review->status === 'published' && $line->refunded_quantity >= $line->quantity)
                    <small class="review-refund">No stamp for a fully refunded item. Your review stays published.</small>
                @endif
            </div>
            @include('marketplace.reviews.rating')
            <p class="preserve-lines">{{ $review->body }}</p>
            @if($product)
                <a class="review-help" href="{{ route('marketplace.public.product', ['slug' => $product->slug, 'review' => $review->id]) }}#product-review-{{ $review->id }}">View my public review</a>
            @endif
            @if($entry['canRevise'])
                <a class="button review-edit" href="{{ route('marketplace.public.reviews.show', [...$params, 'edit' => 1]) }}">Edit and resubmit</a>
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
    @include('marketplace.partials.private-order-help', ['helpLine' => $line])
</div>
@endsection
