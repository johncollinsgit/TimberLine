@php($feedback = app(\App\Services\ManagedWebsite\WebsiteProductReviews::class)->presentation(request(), $site, $product))
@if($feedback)
    <section id="product-reviews" style="max-width:100%;padding-block:2rem;overflow-wrap:anywhere;scroll-margin-top:120px" aria-labelledby="reviews-heading">
        <h2 id="reviews-heading">Customer reviews</h2>
        @forelse($feedback['published'] as $entry)
            <article style="border-top:1px solid currentColor;padding:1rem 0">
                <strong>{{ $entry->rating }} out of 5</strong>
                <small> · Verified purchase · <time datetime="{{ $entry->created_at->toDateString() }}">{{ $entry->created_at->format('M j, Y') }}</time></small>
                <p style="white-space:pre-line">{{ $entry->body }}</p>
            </article>
        @empty
            <p>No published reviews yet.</p>
        @endforelse
        @if($errors->review->any())<p role="alert">{{ $errors->review->first() }}</p>@endif
        @if($feedback['mine'] === 'pending')
            <p role="status">Thanks for your review. It’s waiting for store approval.</p>
        @elseif($feedback['mine'])
            <p>You’ve already reviewed this product.</p>
        @elseif($feedback['eligible'])
            <form style="display:grid;gap:.8rem;max-width:36rem" method="post" action="{{ route('managed-website.store.reviews.store', ['handle' => $product->handle]) }}">
                @csrf
                <h3>Review your purchase</h3>
                <label>Rating
                    <select style="display:block;min-height:46px;font-size:1rem;padding:0 .8rem;width:100%" name="rating" required>
                        <option value="">Choose a rating</option>
                        @foreach([5,4,3,2,1] as $rating)<option value="{{ $rating }}" @selected((int) old('rating') === $rating)>{{ $rating }} out of 5</option>@endforeach
                    </select>
                </label>
                <label>Your review
                    <textarea style="display:block;width:100%;font-size:1rem;box-sizing:border-box;padding:.8rem" rows="5" name="body" minlength="3" maxlength="2000" required aria-describedby="review-privacy">{{ old('body') }}</textarea>
                </label>
                <small id="review-privacy">The store checks reviews before publishing. Your rating and words may appear here. Leave out names, order details and contact information.</small>
                <button class="store-button sn-btn sn-btn-dark" style="min-height:44px" type="submit">Submit for review</button>
            </form>
        @elseif(!$feedback['signed_in'])
            <a style="display:inline-flex;align-items:center;min-height:44px;text-decoration:underline" href="{{ route('managed-website.store.account', ['product' => $product->id]) }}">Sign in to review a purchase</a>
        @else
            <p>You can review this product after your paid order has been fulfilled.</p>
        @endif
    </section>
@endif
