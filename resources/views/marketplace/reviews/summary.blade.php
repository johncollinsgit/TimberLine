@if($productReviewSummary)
    @php
        $average = number_format($productReviewSummary['average'], 1);
        $count = $productReviewSummary['count'];
        $reviewsLabel = \Illuminate\Support\Str::plural('review', $count);
    @endphp
    <a class="review-jump" href="#product-reviews" aria-label="{{ $average }} out of 5 from {{ $count }} verified buyer {{ $reviewsLabel }}">
        @include('marketplace.reviews.star')
        <strong>{{ $average }}</strong>
        <span>{{ $count }} verified {{ $reviewsLabel }}</span>
    </a>
@endif
