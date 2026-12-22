@if($productReviews?->isNotEmpty() || $productReviews?->previousPageUrl())
    <h2>Product reviews</h2>
    @foreach($productReviews as $review)
        <article class="community-entry">
            <header><strong>{{ $review->listing?->title ?? 'Unavailable item' }}</strong><small>{{ $review->listing?->maker?->name }}</small></header>
            @if($review->latestDecision?->action === 'product_review.revise')<small>Revised by shopper</small>@endif
            <p class="preserve-lines">{{ $review->body }}</p>
            @foreach($review->reports->countBy('reason') as $reason => $count)
                <p>{{ \App\Models\Marketplace\ProductReview::REASONS[$reason] }} · {{ $count }}</p>
            @endforeach
            <form method="post" action="{{ route('marketplace.operator.community.product-review', $review->id) }}" class="stack">
                @csrf
                <input type="hidden" name="revision" value="{{ $review->latestDecision?->id ?? 0 }}">
                @if($review->status === 'pending')
                    <button class="button" name="action" value="publish" formnovalidate>Publish</button>
                @elseif($review->reports->isNotEmpty())
                    <button class="button" name="action" value="dismiss" formnovalidate>Dismiss reports</button>
                @endif
                @include('marketplace.reviews.reason')
                @if($review->status === 'pending')
                    <button class="button secondary" name="action" value="reject">Reject review</button>
                @else
                    <button class="button secondary" name="action" value="hide">Hide review</button>
                @endif
            </form>
        </article>
    @endforeach
    {{ $productReviews->links() }}
@endif
