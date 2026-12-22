@if($productReviewSummary)
    @push('head')<link rel="stylesheet" href="/images/marketplace/basket/reviews.css">@endpush
    <section class="review-list" id="product-reviews" aria-labelledby="review-heading">
        <h2 id="review-heading">Verified buyer reviews</h2>
        <small>Reviews earn a private stamp for any rating. No cash value.</small>
        <form class="review-filter" method="get" action="{{ url()->current() }}#product-reviews">
            <select name="review_rating" aria-label="Review rating">
                <option value="">All ratings</option>
                @foreach(range(5, 1) as $stars)
                    <option value="{{ $stars }}" @selected($productReviewRating === $stars)>{{ $stars }} {{ $stars === 1 ? 'star' : 'stars' }} ({{ $productReviewSummary['ratings'][$stars] ?? 0 }})</option>
                @endforeach
            </select>
            <button class="button secondary">Show reviews</button>
        </form>
        @forelse($productReviews as $review)
            <article class="review-entry" id="product-review-{{ $review->id }}" tabindex="-1">
                <header>
                    @include('marketplace.reviews.rating')
                    <time datetime="{{ $review->published_at->toDateString() }}">{{ $review->published_at->format('M j, Y') }}</time>
                </header>
                <p class="preserve-lines">{{ $review->body }}</p>
                @if($review->own_review)
                    <a class="review-manage" href="{{ route('marketplace.public.reviews.manage', $review->id) }}">Manage my review</a>
                @elseif($signedIn)
                    <details>
                        <summary>Report review</summary>
                        <form method="post" action="{{ route('marketplace.public.reviews.report', $review->id) }}">
                            @csrf
                            @include('marketplace.reviews.reason')
                            <button class="button secondary">Send report</button>
                        </form>
                    </details>
                @endif
            </article>
        @empty
            <p>{{ $productReviewRating ? 'No reviews with this rating.' : 'No reviews on this page.' }}</p>
        @endforelse
        @if($productReviews->hasPages())
            <nav aria-label="Product reviews">
                @if($productReviews->previousPageUrl())<a class="button secondary" href="{{ $productReviews->previousPageUrl() }}">Newer reviews</a>@endif
                @if($productReviews->nextPageUrl())<a class="button secondary" href="{{ $productReviews->nextPageUrl() }}">Older reviews</a>@endif
            </nav>
        @endif
    </section>
@endif
