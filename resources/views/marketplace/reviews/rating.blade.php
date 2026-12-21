<span class="review-rating">
    <span class="sr-only">{{ $review->rating }} out of 5 stars</span>
    @foreach(range(1, 5) as $value)
        <span @class(['rated' => $value <= $review->rating])>@include('marketplace.reviews.star')</span>
    @endforeach
</span>
