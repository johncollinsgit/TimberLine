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
    $draftAction = route('marketplace.public.reviews.draft', $params);
    $ratingValue = $restoreDraft ? old('rating') : ($review?->rating ?? $draft['rating'] ?? null);
    $bodyValue = $restoreDraft ? old('body') : ($review?->body ?? $draft['body'] ?? '');
@endphp
<div class="review-page">
    <header>
        <h1>{{ $correcting ? 'Edit review' : ($entry && !$review ? 'Review item' : 'Your review') }}</h1>
        @if($returnNotice)
            <a class="button secondary" href="{{ route('marketplace.public.account.notifications', ['page' => $returnNotice['page']]) }}#review-notice-{{ $returnNotice['key'] }}">Back to alerts</a>
        @else
            <a class="button secondary" href="{{ route('marketplace.public.account.order', $order->id) }}">View order</a>
        @endif
    </header>
    <section class="review-sheet" data-review-draft="{{ $draftKey }}" data-review-revision="{{ $draft['version'] ?? $revision }}">
        <div class="review-item">
            @include('marketplace.partials.sales-image', ['photo' => $order->itemPhoto($line) ?: $line->maker?->avatarUrl()])
            <div><strong>{{ $line->title }}</strong><small>@if($option = $order->itemOption($line)){{ $option }} · @endif{{ $line->maker?->name }}</small></div>
        </div>
        @if($draft)
            <form class="review-draft" method="post" action="{{ $draftAction }}">
                @csrf
                <input type="hidden" name="draft_version" value="{{ $draft['version'] }}">
                <span role="status">Private draft</span>
                <button class="button secondary compact" name="draft_action" value="discard">Discard draft</button>
            </form>
        @endif
        @if(!$entry)
            <p>{{ $line->refunded_quantity >= $line->quantity ? 'This item was fully refunded.' : 'This purchase isn’t eligible for a review.' }}</p>
        @elseif(!$review || $correcting)
            @if($correcting && $review->reason)
                <div class="review-state"><strong>Reason for moderation</strong><p>{{ \App\Models\Marketplace\ProductReview::REASONS[$review->reason] }}</p></div>
            @endif
            <form method="post" action="{{ route('marketplace.public.reviews.store', $params) }}" class="write-review" @if($restoreDraft) data-review-retry @endif>
                @csrf
                @if($correcting)<input type="hidden" name="revision" value="{{ $revision }}">@endif
                @if($draft)<input type="hidden" name="draft_version" value="{{ $draft['version'] }}">@endif
                <p class="review-draft-note" data-review-restored role="status" hidden>Draft restored. Confirm before posting.</p>
                <fieldset>
                    <legend>How was the item?</legend>
                    <div class="review-stars">
                        @foreach(range(1, 5) as $rating)
                            <label>
                                <input type="radio" name="rating" value="{{ $rating }}" required @checked($ratingValue == $rating)>
                                <span class="sr-only">{{ $rating }} {{ Str::plural('star', $rating) }}</span>
                                @include('marketplace.reviews.star')
                            </label>
                        @endforeach
                    </div>
                </fieldset>
                <label for="review-body">Your review</label>
                <textarea id="review-body" name="body" rows="4" maxlength="1500" required placeholder="What worked? What could be better?">{{ is_string($bodyValue) ? $bodyValue : '' }}</textarea>
                <small>Any rating earns one private stamp on publication. No cash value. Full refunds remove the stamp.</small>
                <label class="review-consent"><input type="checkbox" required name="public_review" value="1">
                    <span>Publish without my name after moderation.</span>
                </label>
                <div class="review-submit">
                    <button class="button">{{ $correcting ? 'Resubmit review' : 'Submit public review' }}</button>
                    @if($correcting)
                        <a class="button secondary" href="{{ route('marketplace.public.reviews.show', $params) }}">Back to review</a>
                    @else
                        <button class="button secondary" type="submit" formaction="{{ $draftAction }}" formnovalidate name="draft_action" value="save">Save draft</button>
                    @endif
                </div>
            </form>
        @else
            <div class="review-state">
                <strong>{{ $review->statusLabel() }}</strong>
                @if($review->reason)<p>{{ \App\Models\Marketplace\ProductReview::REASONS[$review->reason] }}</p>@endif
                @if($entry['stamp'])
                    <small class="review-stamp">Review stamp earned · Private</small>
                @elseif($review->status === 'published' && $line->refunded_quantity >= $line->quantity)
                    <small class="review-refund">No stamp for a fully refunded item. Your review stays published.</small>
                @endif
            </div>
            @include('marketplace.reviews.rating')
            <p class="preserve-lines">{{ $review->body }}</p>
            <div class="review-result-actions">
                @if($product)
                    <a class="review-help" href="{{ route('marketplace.public.product', ['slug' => $product->slug, 'review' => $review->id]) }}#product-review-{{ $review->id }}">View my public review</a>
                @endif
                <a class="review-help" href="{{ route('marketplace.public.reviews.index') }}">My reviews</a>
            </div>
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
    @if($returnNotice)
        <a class="button secondary" href="{{ route('marketplace.public.account.order', $order->id) }}">View order</a>
    @endif
    @include('marketplace.partials.private-order-help', ['helpLine' => $line])
</div>
@endsection
